<?php

namespace App\Services\Members;

use App\Models\Members\WordPressRegistration;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

class WordPressImport
{
    public function __construct(private WordPressImportPreview $preview, private WordPressMembershipLinker $linker) {}

    /**
     * @param list<array{record: ?stdClass, references: list<string>}> $rows
     *
     * @return array<string, mixed>
     */
    public function preview(array $rows, string $hash): array
    {
        $result = $this->preview->compare($rows);
        $token = Crypt::encryptString(json_encode([
            'file' => $hash,
            'actor' => requiredAuthUser()->id,
            'expires' => now()->addMinutes(30)->timestamp,
            'assessment' => hash('sha256', serialize($result)),
        ], JSON_THROW_ON_ERROR));

        return [...$result, 'confirmation' => $token];
    }

    /**
     * @param list<array{record: ?stdClass, references: list<string>}> $rows
     *
     * @return array{inserted: int, skipped: int, linked: int, refreshed?: int}
     */
    public function store(array $rows, string $hash, string $token): array
    {
        try {
            $preview = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            throw ValidationException::withMessages(['file' => 'Preview this file again before confirming.']);
        }
        if (($preview['file'] ?? null) !== $hash || ($preview['actor'] ?? null) !== requiredAuthUser()->id
            || ($preview['expires'] ?? 0) <= now()->timestamp) {
            throw ValidationException::withMessages(['file' => 'The file or session changed. Preview the file again.']);
        }

        return WordPressRegistration::transaction(function () use ($rows, $preview): array {
            $ids = array_column(array_column($rows, 'record'), 'id');
            if (count($ids) !== count($rows)) {
                throw ValidationException::withMessages(['file' => 'Fix invalid rows before importing.']);
            }
            if (count(array_unique($ids)) !== count($rows)) {
                throw ValidationException::withMessages(['file' => 'Remove duplicate registration IDs and preview again.']);
            }
            $existing = WordPressRegistration::query()
                ->whereIn('registration_id', $ids)
                ->lockForUpdate()
                ->get()
                ->keyBy('registration_id');
            $pending = [];
            $refresh = [];
            foreach ($rows as $index => ['record' => $row]) {
                if (!$row) {
                    throw ValidationException::withMessages(['file' => 'Fix invalid rows before importing.']);
                }
                $saved = $existing->get($row->id);
                if (!$saved) {
                    $pending[$index] = $row;
                } elseif (serialize($saved->source_data) !== serialize($row)) {
                    if (config('features.migration_mode') && $this->billingUpdate($saved->source_data, $row)) {
                        $refresh[$index] = $saved;

                        continue;
                    }

                    throw ValidationException::withMessages([
                        'file' => "Registration {$row->id} differs from its saved copy. No changes were made.",
                    ]);
                }
            }
            if (!$pending && !$refresh) {
                return ['inserted' => 0, 'skipped' => count($rows), 'linked' => 0];
            }
            $result = $this->preview->compare($rows);
            if (hash('sha256', serialize($result)) !== $preview['assessment']) {
                throw ValidationException::withMessages(['file' => 'The results changed. Preview the file again.']);
            }

            foreach ($refresh as $index => $saved) {
                $row = $rows[$index]['record'];
                if (!$row || $row->source_conflict || isset($result['rows'][$index]['reference_conflict'])) {
                    throw ValidationException::withMessages(['file' => 'Check conflicting billing references.']);
                }
                $saved->source_data = $row;
                $saved->revision++;
                $saved->save();
            }

            $linked = 0;
            $groups = [];
            foreach ($pending as $index => $row) {
                $assessment = $result['rows'][$index];
                $registration = WordPressRegistration::query()->create([
                    'imported_by' => requiredAuthUser()->id,
                    'registration_id' => $row->id,
                    'source_data' => $row,
                    'status' => $assessment['status'] === 'incomplete' ? 'incomplete' : 'review',
                    'reason' => $assessment['reason'],
                ]);
                if (isset($assessment['primary'])) {
                    $groups[$assessment['primary'] - 1][$index] = $registration;
                } elseif ($this->linker->automatic($registration, $assessment['status'])) {
                    $linked++;
                }
            }
            foreach ($groups as $leader => $group) {
                if (!isset($group[$leader])) {
                    continue;
                }
                $primary = $group[$leader];
                unset($group[$leader]);
                $linked += $this->linker->consolidate($primary, $result['rows'][$leader]['status'], $group);
            }

            $summary = ['inserted' => count($pending), 'skipped' => $existing->count() - count($refresh), 'linked' => $linked];
            if ($refresh) {
                $summary['refreshed'] = count($refresh);
            }
            activity('wordpress-import')->causedBy(requiredAuthUser())->withProperties($summary)->log('imported');

            return $summary;
        });
    }

    /** Keep identity, terms, historical references and review decisions intact. Mollie verifies native billing. */
    private function billingUpdate(stdClass $previous, stdClass $next): bool
    {
        $identity = static function (stdClass $row): array {
            $fields = (array) $row;
            unset($fields['payments'], $fields['subscription']);
            $subscription = (array) $row->subscription;
            unset($subscription['status']);

            return [$fields, $subscription];
        };
        if ($identity($previous) !== $identity($next)) {
            return false;
        }
        $payments = array_column($next->payments, null, 'id');
        foreach ($previous->payments as $payment) {
            $current = $payments[$payment->id] ?? null;
            if (!$current || $payment->amount !== $current->amount || $payment->created_at !== $current->created_at) {
                return false;
            }
        }

        return true;
    }
}
