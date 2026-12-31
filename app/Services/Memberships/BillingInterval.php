<?php

namespace App\Services\Memberships;

use Illuminate\Support\Carbon;

final readonly class BillingInterval
{
    private const array LIMITS = ['day' => 365, 'week' => 52, 'month' => 12];

    /** @param key-of<self::LIMITS> $unit */
    private function __construct(private int $count, private string $unit) {}

    public static function parse(?string $value): ?self
    {
        // Existing annual plans and purchases predate Mollie's interval format.
        if ($value === '1 year') {
            return new self(12, 'month');
        }

        if (!preg_match('/\A([1-9][0-9]{0,2}) (day|week|month)s?\z/', $value ?? '', $parts)) {
            return null;
        }

        $count = (int) $parts[1];
        $unit = $parts[2];

        return $count <= self::LIMITS[$unit] ? new self($count, $unit) : null;
    }

    public function forMollie(): string
    {
        return $this->count . ' ' . $this->unit . ($this->count === 1 ? '' : 's');
    }

    public function endFrom(Carbon $start): Carbon
    {
        return match ($this->unit) {
            'day' => $start->copy()->addDays($this->count),
            'week' => $start->copy()->addWeeks($this->count),
            'month' => $start->copy()->addMonthsNoOverflow($this->count),
        };
    }
}
