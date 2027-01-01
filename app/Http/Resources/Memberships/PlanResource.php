<?php

namespace App\Http\Resources\Memberships;

use App\Models\Memberships\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Plan
 */
class PlanResource extends JsonResource
{
    public static $wrap;

    /**
     * @return array{
     *     id: string,
     *     name: string,
     *     description: string|null,
     *     terms: string|null,
     *     kind: array{value: string, name: string},
     *     audience: array{value: string, name: string},
     *     price: string,
     *     currency: array{value: string, name: string},
     *     billing_interval: string|null,
     *     duration_days: int|null,
     *     visits: int|null,
     *     weekly_limit: int|null,
     *     active: bool
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'terms' => $this->terms,
            'kind' => $this->kind->toArray(),
            'audience' => $this->audience->toArray(),
            'price' => (string) $this->price,
            'currency' => $this->currency->toArray(),
            'billing_interval' => $this->billing_interval === null ? null : (string) $this->billing_interval,
            'duration_days' => $this->duration_days === null ? null : (int) $this->duration_days,
            'visits' => $this->visits === null ? null : (int) $this->visits,
            'weekly_limit' => $this->weekly_limit === null ? null : (int) $this->weekly_limit,
            'active' => $this->active,
        ];
    }
}
