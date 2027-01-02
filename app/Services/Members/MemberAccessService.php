<?php

namespace App\Services\Members;

use App\Enums\Memberships\PlanKind;
use App\Models\Billing\PaymentReference;
use App\Models\Members\AccessGrant;
use App\Models\Memberships\Purchase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use LogicException;

class MemberAccessService
{
    public function grant(Purchase $purchase, PaymentReference $payment, ?Carbon $starts = null, ?Carbon $ends = null): void
    {
        $starts ??= $this->periodStart($purchase);

        $this->createGrant($purchase, $payment->id, $starts, $ends ?? $this->periodEnd($starts, $purchase));
    }

    /**
     * Fixed memberships extend from the member's latest fixed expiry so an early purchase preserves unused days.
     * Recurring plans and stamp cards only extend access from the same purchase.
     */
    public function periodStart(Purchase $purchase, ?Carbon $at = null): Carbon
    {
        $at ??= Carbon::now();
        $lastEnd = AccessGrant::query()
            ->whereNull('access_hold')
            ->where('person_id', $purchase->person_id)
            ->where('kind', $purchase->kind)
            ->when($purchase->kind !== PlanKind::Fixed, fn ($query) => $query->where('purchase_id', $purchase->id))
            ->max('ends_at');

        $lastEnd = $lastEnd === null ? null : Carbon::parse($lastEnd);

        return $lastEnd?->gt($at) ? $lastEnd : $at;
    }

    /** Exclusive local midnight, also used as Mollie's first scheduled charge date. */
    public function periodEnd(Carbon $starts, Purchase $purchase): Carbon
    {
        $end = $starts->copy()->setTimezone(Config::string('app.gym_timezone'))->startOfDay();

        return match ($purchase->kind) {
            PlanKind::Recurring => $purchase->interval?->endFrom($end)
                ?? throw new LogicException('A recurring purchase needs a valid billing interval.'),
            default => $end->addDays($purchase->duration_days ?? 0),
        };
    }

    private function createGrant(Purchase $purchase, ?string $paymentReferenceId, Carbon $starts, ?Carbon $ends): void
    {
        AccessGrant::create([
            'person_id' => $purchase->person_id,
            'purchase_id' => $purchase->id,
            'payment_reference_id' => $paymentReferenceId,
            'kind' => $purchase->kind,
            'remaining_visits' => $purchase->kind === PlanKind::StampCard ? $purchase->visits : null,
            'weekly_limit' => $purchase->weekly_limit,
            'starts_at' => $starts,
            'ends_at' => $ends?->copy()->utc(),
        ]);
    }
}
