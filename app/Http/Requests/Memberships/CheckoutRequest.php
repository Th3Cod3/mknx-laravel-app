<?php

namespace App\Http\Requests\Memberships;

use App\Enums\Memberships\Audience;
use App\Models\Memberships\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use jbboehr\Rensei\Parse;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $audience = Str::isUuid($this->input('plan_id'), 7)
            ? Plan::query()
                ->where('id', $this->input('plan_id'))
                ->value('audience')
            : null;

        $childrenRules = ['children' => ['exclude']];
        if ($audience === Audience::Child) {
            $childrenRules = [
                'children' => [
                    'required',
                    'array',
                    'list',
                    'max:10',
                    'min:1',
                ],
                'children.*.id' => ['nullable', 'uuid:7', Parse::string()],
                'children.*.first_name' => [
                    'required_without:children.*.id',
                    'string',
                    'max:255',
                    Parse::string(),
                ],
                'children.*.last_name' => [
                    'required_without:children.*.id',
                    'string',
                    'max:255',
                    Parse::string(),
                ],
                'children.*.email' => [
                    'nullable',
                    'email',
                    'max:255',
                    Parse::string(),
                ],
            ];
        }

        return [
            'plan_id' => [
                'bail',
                'required',
                'uuid:7',
                Rule::exists('plans', 'id')
                    ->where('active', true),
                Parse::string(),
            ],
            'checkout_token' => ['required', 'uuid', Parse::string()],
            'terms_signature' => [
                'required',
                'string',
                'size:64',
                Parse::string(),
            ],
            'accepted_terms' => ['accepted', Parse::accepted()],
            ...$childrenRules,
        ];
    }
}
