<?php

namespace App\Enums\Memberships;

enum PlanKind: string
{
    case Recurring = 'recurring';
    case Fixed = 'fixed';
    case StampCard = 'stamp_card';

    public function label(): string
    {
        return match ($this) {
            self::Recurring => 'Recurring subscription',
            self::Fixed => 'Fixed-duration subscription',
            self::StampCard => 'Stamp card',
        };
    }
}
