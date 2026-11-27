<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use jbboehr\Rensei\Parse;

class StoreImpersonationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return requiredAuthUser()->can('viewAny', User::class);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'uuid', Parse::string()],
        ];
    }
}
