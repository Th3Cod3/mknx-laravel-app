<?php

namespace App\Http\Requests\Members;

use App\Services\Auth\ImpersonationService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;

class PreviewWordPressImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return !$this->session()->has(ImpersonationService::SESSION_KEY);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'file' => ['bail', 'required', 'file', 'max:2048', 'extensions:json'],
        ];
    }

    /** @return list<array{record: ?stdClass, references: list<string>}> */
    public function registrations(): array
    {
        try {
            $document = json_decode($this->validated('file')->getContent(), false, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages(['file' => 'Choose a valid JSON export. The file is malformed or too deeply nested.']);
        }

        if (!is_object($document) || ($document->version ?? null) !== 1 || count((array) $document) !== 2
            || !is_array($document->registrations ?? null) || count($document->registrations) < 1
            || count($document->registrations) > 1000) {
            throw ValidationException::withMessages(['file' => 'Use a version 1 export with 1 to 1,000 registrations.']);
        }

        $rows = [];
        foreach ($document->registrations as $row) {
            $rows[] = [
                'record' => $this->validateRegistration($row),
                'references' => $this->references($row),
            ];
        }

        return $rows;
    }

    /** @return list<string> Keep usable identifiers even when another field fails validation. */
    private function references(mixed $row): array
    {
        $references = [];
        if (is_int($row->id ?? null) && $row->id > 0) {
            $references[] = 'registration:' . $row->id;
        }
        if (is_string($row->subscription->id ?? null)) {
            $references[] = 'subscription:' . $row->subscription->id;
        }
        if (is_array($row->payments ?? null)) {
            foreach ($row->payments as $payment) {
                if (is_string($payment->id ?? null)) {
                    $references[] = 'payment:' . $payment->id;
                }
            }
        }

        return $references;
    }

    private function validateRegistration(mixed $row): ?stdClass
    {
        if (!$row instanceof stdClass || !is_int($row->id ?? null) || $row->id < 1
            || !is_int($row->option_id ?? null) || !is_bool($row->source_conflict ?? null)
            || !is_array($row->payments ?? null) || count($row->payments) > 250
            || !property_exists($row, 'subscription')) {
            return null;
        }

        $money = ['required', 'string', 'regex:/^(?:0|[1-9]\d{0,7})\.\d{2}$/D'];
        $date = ['required', 'string', 'date_format:Y-m-d H:i:s'];
        $rules = [
            'id' => ['required'],
            'option_id' => ['required'],
            'source_conflict' => ['required'],
            'customer_id' => ['required', 'string', 'max:100', 'regex:/^cst_[a-zA-Z0-9]+$/D'],
            'email' => ['required', 'string', 'max:255', 'email'],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'birthdate' => ['nullable', 'string', 'date_format:Y-m-d', 'before_or_equal:today'],
            'phone' => ['nullable', 'string', 'max:255'],
            'plan' => ['required', 'string', 'max:255'],
            'price' => $money,
            'currency' => ['required', 'string', 'in:EUR'],
            'interval' => ['required', 'string', 'in:1 month'],
            'created_at' => $date,
            'payments' => ['present'],
            'subscription' => ['nullable'],
        ];
        if (!$this->validFields($row, $rules)) {
            return null;
        }

        foreach ($row->payments as $payment) {
            if (!$this->validFields($payment, [
                'id' => ['required', 'string', 'max:100', 'regex:/^(tr|ord)_[a-zA-Z0-9]+$/D'],
                'status' => ['required', 'string', 'in:open,pending,authorized,paid,cancelled,canceled,failed,expired,charged_back,refunded'],
                'amount' => $money,
                'created_at' => $date,
            ])) {
                return null;
            }
        }

        if ($row->subscription !== null && !$this->validFields($row->subscription, [
            'id' => ['required', 'string', 'max:100', 'regex:/^sub_[a-zA-Z0-9]+$/D'],
            'status' => ['required', 'string', 'in:pending,active,canceled,cancelled,suspended,completed'],
            'amount' => $money,
            'created_at' => $date,
        ])) {
            return null;
        }

        return $row;
    }

    /** @param array<string, list<string>> $rules */
    private function validFields(mixed $record, array $rules): bool
    {
        if (!$record instanceof stdClass || array_diff_key((array) $record, $rules)) {
            return false;
        }

        return Validator::make((array) $record, $rules)
            ->stopOnFirstFailure()
            ->passes();
    }
}
