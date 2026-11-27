<?php

namespace App\Enums\Billing;

use App\Enums\Concern\LangOptions;

enum Currency: string
{
    use LangOptions;
    case EUR = 'EUR';

    public function label(): string
    {
        return $this->value;
    }
}
