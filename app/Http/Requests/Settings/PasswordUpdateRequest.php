<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;
use jbboehr\Rensei\Parse;

class PasswordUpdateRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password', Parse::string()],
            'password' => ['required', 'string', Password::default(), 'confirmed', Parse::string()],
        ];
    }

    /** @return array{current_password: string, password: string} */
    public function passwordData(): array
    {
        return $this->validated();
    }
}
