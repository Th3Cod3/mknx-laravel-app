<?php

namespace App\Http\Requests\Members;

use App\Services\Auth\ImpersonationService;
use Illuminate\Foundation\Http\FormRequest;

class ResolveWordPressRegistrationRequest extends FormRequest
{
    /** Determine if the user is authorized to make this request. */
    public function authorize(): bool
    {
        return !$this->session()->has(ImpersonationService::SESSION_KEY);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'revision' => ['required', 'integer', 'min:1'],
            'action' => ['required', 'string', 'in:link,historical,duplicate,ignored,reopen'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'verified' => ['boolean', 'required_if:action,link', 'accepted_if:action,link'],
            'guardian_first_name' => ['nullable', 'string', 'max:255'],
            'guardian_last_name' => ['nullable', 'string', 'max:255'],
            'child' => ['nullable', 'string', 'max:36'],
        ];
    }
}
