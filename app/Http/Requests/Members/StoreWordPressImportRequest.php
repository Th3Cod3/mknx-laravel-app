<?php

namespace App\Http\Requests\Members;

class StoreWordPressImportRequest extends PreviewWordPressImportRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'confirmation' => ['required', 'string', 'max:2048'],
            'confirmed' => ['accepted'],
        ];
    }
}
