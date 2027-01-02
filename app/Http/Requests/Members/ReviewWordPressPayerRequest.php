<?php

namespace App\Http\Requests\Members;

use App\Services\Auth\ImpersonationService;
use Illuminate\Foundation\Http\FormRequest;

class ReviewWordPressPayerRequest extends FormRequest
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
            'rows.*' => ['array:id,revision,action,child,acknowledged'],
            'rows.*.acknowledged' => ['sometimes', 'boolean'],
            'rows.*.id' => ['required', 'uuid', 'distinct:ignore_case'],
            'rows.*.revision' => ['required', 'integer', 'min:1'],
            'rows.*.action' => [
                'required',
                'string',
                'in:link,same_person,paid_for_adult,historical,duplicate,ignored,skip',
            ],
            'rows.*.child' => ['nullable', 'string', 'max:36'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'verified' => ['required', 'boolean', 'accepted'],
            'guardian_first_name' => ['nullable', 'string', 'max:255'],
            'guardian_last_name' => ['nullable', 'string', 'max:255'],
        ];
    }
}
