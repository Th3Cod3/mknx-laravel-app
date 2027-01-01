<?php

namespace App\Http\Resources\Members;

use App\Models\Memberships\Purchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

/**
 * @mixin Purchase
 */
class DashboardPaymentResource extends JsonResource
{
    /** @return array{id: string, plan_name: string, person_name: string, price: string, currency: array{value: string, name: string}, checkout_id: string|null} */
    public function toArray(Request $request): array
    {
        $person = $this->person ?? throw new LogicException('A purchase must reference an existing person.');
        $checkoutId = $this->resource->buyerCheckoutId();

        return [
            'id' => $this->id,
            'checkout_id' => $checkoutId === null ? null : (string) $checkoutId,
            'plan_name' => $this->plan_name,
            'person_name' => trim($person->first_name . ' ' . $person->last_name),
            'price' => (string) $this->price,
            'currency' => $this->currency->toArray(),
        ];
    }
}
