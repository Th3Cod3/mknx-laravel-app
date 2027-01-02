<?php

namespace App\Http\Requests\Members;

use App\Services\Auth\ImpersonationService;
use Illuminate\Foundation\Http\FormRequest;

class BulkWordPressReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return !$this->session()->has(ImpersonationService::SESSION_KEY);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'list', 'max:1000'],
            'rows.*' => ['array:id,revision'],
            'rows.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'rows.*.revision' => ['required', 'integer', 'min:1'],
            'action' => ['required', 'string', 'in:historical,ignored,recover'],
            'notes' => ['required', 'string', 'max:1000'],
        ];
    }
}
