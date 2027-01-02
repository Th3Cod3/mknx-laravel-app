<?php

namespace App\Http\Resources\Members;

use App\Enums\Memberships\PlanKind;
use App\Models\Members\AccessGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

/**
 * @mixin AccessGrant
 */
class AccessGrantResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $person = $this->person ?? throw new LogicException('An access grant must reference an existing person.');

        return [
            'id' => (string) $this->id,
            'kind' => $this->kind->toArray(),
            'plan_name' => $this->purchase->plan_name ?? $this->kind->label(),
            'held' => $this->access_hold !== null,
            'status' => match (true) {
                in_array($this->access_hold, ['charged_back', 'refunded'], true) => $this->access_hold,
                $this->ends_at !== null && $this->ends_at->lte(now()) => 'expired',
                $this->access_hold !== null => 'pending_verification',
                $this->starts_at->isFuture() => 'scheduled',
                $this->remaining_visits !== null && $this->remaining_visits <= 0 => 'exhausted',
                default => 'active',
            },
            'starts_at' => $this->starts_at->toIso8601String(),
            'remaining_visits' => $this->remaining_visits === null ? null : (int) $this->remaining_visits,
            'total_visits' => $this->when(isset($this->purchase->visits), fn () => (int) $this->purchase?->visits),
            'ends_at' => $this->ends_at === null ? null : (string) $this->ends_at->toIso8601String(),
            'auto_renews_on' => $this->when(
                $this->purchase?->relationLoaded('subscription') === true,
                fn () => $this->kind === PlanKind::Recurring
                    ? $this->purchase?->subscription?->provider_next_payment_date?->toDateString()
                    : null,
            ),
            'person' => ['id' => $person->id, 'name' => $person->name],
        ];
    }
}
