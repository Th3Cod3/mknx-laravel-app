<?php

namespace App\Enums\Memberships;

enum Audience: string
{
    case Adult = 'adult';
    case Child = 'child';
    case All = 'all';

    public function label(): string
    {
        return match ($this) {
            self::Adult => 'Adults',
            self::Child => 'Children',
            self::All => 'Everyone',
        };
    }
}
