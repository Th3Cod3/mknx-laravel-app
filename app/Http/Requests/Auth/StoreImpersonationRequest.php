<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StoreImpersonationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return requiredAuthUser()->can('viewAny', User::class);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'uuid'],
        ];
    }
}
