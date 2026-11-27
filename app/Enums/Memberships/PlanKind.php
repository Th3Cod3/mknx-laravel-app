<?php

namespace App\Enums\Memberships;

use App\Enums\Concern\LangOptions;

enum PlanKind: string
{
    use LangOptions;
    case Recurring = 'recurring';
    case Fixed = 'fixed';
    case StampCard = 'stamp_card';

    public function label(): string
    {
        return __('memberships.plan_kinds.' . $this->value);
    }
}
