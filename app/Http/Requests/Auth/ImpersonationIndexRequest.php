<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use jbboehr\Rensei\Parse;

class ImpersonationIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return requiredAuthUser()->can('viewAny', User::class);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100', Parse::string()],
            'page' => ['sometimes', 'integer', 'min:1', Parse::integer()],
        ];
    }
}
