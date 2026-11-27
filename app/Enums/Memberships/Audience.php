<?php

namespace App\Enums\Memberships;

use App\Enums\Concern\LangOptions;

enum Audience: string
{
    use LangOptions;
    case Adult = 'adult';
    case Child = 'child';
    case All = 'all';

    public function label(): string
    {
        return __('memberships.audiences.' . $this->value);
    }
}
