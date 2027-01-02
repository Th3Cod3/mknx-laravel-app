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
     * @return array{inserted: int, skipped: int, linked: int}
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
            foreach ($rows as $index => ['record' => $row]) {
                if (!$row) {
                    throw ValidationException::withMessages(['file' => 'Fix invalid rows before importing.']);
                }
                $saved = $existing->get($row->id);
                if (!$saved) {
                    $pending[$index] = $row;
                } elseif (serialize($saved->source_data) !== serialize($row)) {
                    throw ValidationException::withMessages([
                        'file' => "Registration {$row->id} differs from its saved copy. No changes were made.",
                    ]);
                }
            }
            if (!$pending) {
                return ['inserted' => 0, 'skipped' => count($rows), 'linked' => 0];
            }
            $result = $this->preview->compare($rows);
            if (hash('sha256', serialize($result)) !== $preview['assessment']) {
                throw ValidationException::withMessages(['file' => 'The results changed. Preview the file again.']);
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

            $summary = ['inserted' => count($pending), 'skipped' => $existing->count(), 'linked' => $linked];
            activity('wordpress-import')->causedBy(requiredAuthUser())->withProperties($summary)->log('imported');

            return $summary;
        });
    }
}
