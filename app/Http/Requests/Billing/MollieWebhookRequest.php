<?php

namespace App\Http\Requests\Billing;

use Illuminate\Foundation\Http\FormRequest;
use jbboehr\Rensei\Parse;

class MollieWebhookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'id' => [
                'required',
                'string',
                'max:100',
                'regex:/\Atr_[a-zA-Z0-9_-]+\z/',
                Parse::string(),
            ],
        ];
    }
}
