<?php

namespace App\Http\Controllers\Members;

use App\Http\Controllers\Controller;
use App\Http\Requests\Members\BulkWordPressReviewRequest;
use App\Http\Requests\Members\ResolveWordPressRegistrationRequest;
use App\Http\Requests\Members\ReviewWordPressPayerRequest;
use App\Http\Resources\Members\WordPressRegistrationResource;
use App\Models\ActivityLog\Activity;
use App\Models\Members\WordPressRegistration;
use App\Models\User;
use App\Services\Auth\ImpersonationService;
use App\Services\Members\WordPressImportPreview;
use App\Services\Members\WordPressMembershipLinker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WordPressRegistrationController extends Controller
{
    public function index(WordPressImportPreview $preview): JsonResponse
    {
        abort_if(session()->has(ImpersonationService::SESSION_KEY), Response::HTTP_FORBIDDEN);
        $rows = WordPressRegistration::query()->orderBy('registration_id')->get();

        $recovered = [];
        foreach ($rows as $row) {
            $source = $row->source_data;
            if ($row->status === 'review' && $row->revision === 1 && $preview->hasLaterPayment($source)) {
                $recovered[] = $row;
            }
        }

        return WordPressRegistrationResource::collection($rows)
            ->additional(['recoverable' => array_keys($this->eligible($recovered, $preview))])
            ->response()
            ->header('Cache-Control', 'private, no-store');
    }

    public function show(WordPressRegistration $registration): JsonResponse
    {
        abort_if(session()->has(ImpersonationService::SESSION_KEY), Response::HTTP_FORBIDDEN);
        $email = Str::lower($registration->source_data->email);
        $peers = WordPressRegistration::query()
            ->where('status', 'review')
            ->where('id', '!=', $registration->id)
            ->orderBy('registration_id')
            ->get()
            ->filter(fn ($row) => Str::lower($row->source_data->email) === $email)
            ->values();
        $payer = User::query()->where(DB::raw('LOWER(email)'), $email)->with('person.children')->first();
        $history = Activity::query()
            ->where('log_name', 'wordpress-review')
            ->where('subject_type', $registration->getMorphClass())
            ->where('subject_id', $registration->id)
            ->orderByDesc('id')
            ->get(['description', 'created_at', 'properties'])
            ->map(fn ($item) => [
                'action' => $item->description,
                'date' => $item->created_at?->toDateTimeString(),
                'notes' => Crypt::decryptString($item->getProperty('notes')),
            ]);

        return (new WordPressRegistrationResource($registration))->additional([
            'history' => $history,
            'peers' => WordPressRegistrationResource::collection($peers),
            'payer' => $payer?->person ? $payer->person->first_name . ' ' . $payer->person->last_name : null,
            'children' => $payer?->person?->children->map(fn ($child) => [
                'title' => $child->first_name . ' ' . $child->last_name . ' · '
                    . ($child->birthdate?->toDateString() ?? 'Birthdate unknown'),
                'value' => $child->id,
            ]) ?? [],
        ])->response()->header('Cache-Control', 'private, no-store');
    }

    public function update(
        ResolveWordPressRegistrationRequest $request,
        WordPressRegistration $registration,
        WordPressMembershipLinker $linker,
    ): JsonResponse {
        $data = $request->validated();
        $revision = $request->integer('revision');
        WordPressRegistration::transaction(function () use ($data, $registration, $linker, $revision): void {
            $row = WordPressRegistration::query()->where('id', $registration->id)->lockForUpdate()->firstOrFail();
            $action = $data['action'];
            $this->checkDecision($row, $action, $revision);
            if ($action === 'link') {
                $linker->reviewed($row, $data);
            }
            $this->recordDecision($row, $action, $data['notes'] ?? null);
        });

        return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
    }

    public function bulk(
        BulkWordPressReviewRequest $request,
        WordPressImportPreview $preview,
        WordPressMembershipLinker $linker,
    ): JsonResponse {
        $data = $request->validated();
        $revisions = array_column($data['rows'], 'revision', 'id');
        WordPressRegistration::transaction(function () use ($data, $revisions, $preview, $linker): void {
            $rows = WordPressRegistration::query()->whereIn('id', array_keys($revisions))->lockForUpdate()->get();
            if ($rows->count() !== count($revisions)) {
                throw ValidationException::withMessages(['rows' => 'Reload the list and check the selection.']);
            }
            $recover = $data['action'] === 'recover';
            $eligible = $recover ? $this->eligible(array_values($rows->all()), $preview) : [];
            foreach ($rows as $row) {
                $this->checkDecision($row, $data['action'], (int) ($revisions[$row->id] ?? 0));
                if ($recover && (!isset($eligible[$row->id]) || !$linker->automatic($row, $eligible[$row->id]))) {
                    throw ValidationException::withMessages(['rows' => 'A match requires review. Refresh the list.']);
                }
                $this->recordDecision($row, $data['action'], $data['notes'] ?? null);
            }
        });

        return response()->json(['saved' => count($revisions)])->header('Cache-Control', 'private, no-store');
    }

    public function payer(ReviewWordPressPayerRequest $request, WordPressMembershipLinker $linker): JsonResponse
    {
        $data = $request->validated();
        $decisions = array_column($data['rows'], null, 'id');
        $saved = WordPressRegistration::transaction(function () use ($data, $decisions, $linker): int {
            $rows = WordPressRegistration::query()
                ->whereIn('id', array_keys($decisions))
                ->lockForUpdate()
                ->get()
                ->sortBy(fn ($row) => match (true) {
                    in_array($decisions[$row->id]['action'] ?? null, ['paid_for_adult', 'same_person'], true) => 1,
                    $row->source_data->option_id === 5 => 2,
                    default => 0,
                });
            $emails = $rows->map(fn ($row) => Str::lower($row->source_data->email))->unique();
            if ($rows->count() !== count($decisions) || $emails->count() !== 1) {
                throw ValidationException::withMessages(['rows' => 'Review one payer email at a time.']);
            }
            $saved = 0;
            $warnings = [];
            $positions = array_flip(array_keys($decisions));
            $payerLinked = false;
            foreach ($rows as $row) {
                $decision = $decisions[$row->id] ?? null;
                if (!isset($decision['action'], $decision['revision'])) {
                    throw ValidationException::withMessages(['rows' => 'Reload the review list.']);
                }
                $action = $decision['action'];
                $this->checkDecision($row, $action, (int) $decision['revision']);
                if ($action === 'skip') {
                    continue;
                }
                $warning = null;
                if (in_array($action, ['link', 'same_person', 'paid_for_adult'], true)) {
                    if ($action === 'link' && $row->source_data->option_id === 4) {
                        if ($payerLinked) {
                            throw ValidationException::withMessages(['rows' => 'Choose one payer membership.']);
                        }
                        $payerLinked = true;
                    }
                    $warning = $linker->reviewed($row, [
                        ...$decision,
                        'guardian_first_name' => $data['guardian_first_name'] ?? null,
                        'guardian_last_name' => $data['guardian_last_name'] ?? null,
                    ]);
                    if ($warning && empty($decision['acknowledged'])) {
                        $warnings["rows.{$positions[$row->id]}.acknowledged"] = $warning;

                        continue;
                    }
                }
                $this->recordDecision($row, $action, $data['notes'] ?? null, $warning);
                $saved++;
            }
            if ($warnings) {
                throw ValidationException::withMessages($warnings);
            }
            if (!$saved) {
                throw ValidationException::withMessages(['rows' => 'Choose at least one decision.']);
            }

            return $saved;
        });

        return response()->json(['saved' => $saved])->header('Cache-Control', 'private, no-store');
    }

    /**
     * @param list<WordPressRegistration> $rows
     *
     * @return array<string, string>
     */
    private function eligible(array $rows, WordPressImportPreview $preview): array
    {
        if (!$rows) {
            return [];
        }
        $input = [];
        foreach ($rows as $row) {
            $source = $row->source_data;
            if ($row->revision !== 1 || !$preview->hasLaterPayment($source)) {
                return [];
            }
            $references = ['registration:' . $source->id, 'subscription:' . $source->subscription->id];
            foreach ($source->payments as $payment) {
                $references[] = 'payment:' . $payment->id;
            }
            $input[] = ['record' => $source, 'references' => $references];
        }
        $eligible = [];
        foreach ($preview->compare($input)['rows'] as $index => $assessment) {
            if (in_array($assessment['status'], ['new', 'matched'], true)) {
                $eligible[$rows[$index]->id] = $assessment['status'];
            }
        }

        return $eligible;
    }

    private function checkDecision(WordPressRegistration $row, string $action, int $revision): void
    {
        $allowed = $action === 'reopen'
            ? in_array($row->status, ['historical', 'ignored', 'duplicate'], true)
            : $row->status === 'review';
        if (!$allowed || $row->purchase_id || $row->revision !== $revision) {
            throw ValidationException::withMessages(['action' => 'A record changed. Reload the review list.']);
        }
    }

    private function recordDecision(
        WordPressRegistration $row,
        string $action,
        ?string $notes,
        ?string $warning = null,
    ): void {
        $row->status = match ($action) {
            'link', 'same_person', 'paid_for_adult' => 'resolved',
            'recover' => 'confirmed',
            'reopen' => 'review',
            default => $action,
        };
        $row->revision++;
        $row->resolved_by = $action === 'reopen' ? null : requiredAuthUser()->id;
        $row->resolved_at = $action === 'reopen' ? null : now();
        $row->notes = $notes;
        $row->save();
        $auditNotes = $warning ? trim("{$notes}\nAcknowledged: {$warning} Kept the payer’s profile.") : ($notes ?? '');
        activity('wordpress-review')
            ->performedOn($row)
            ->causedBy(requiredAuthUser())
            ->withProperties(['notes' => Crypt::encryptString($auditNotes)])
            ->log($action);
    }
}
