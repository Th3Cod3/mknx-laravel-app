<?php

namespace App\Http\Resources\Billing;

use App\Enums\Billing\Currency;
use App\Enums\Memberships\PlanKind;
use App\Models\Memberships\Purchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;

/**
 * @mixin Purchase
 */
class PaymentPurchaseResource extends JsonResource
{
    public static $wrap;

    /**
     * @return array{
     *     id: string, plan_name: string, kind: array{value: string, name: string},
     *     price: string, billing_interval: string|null, currency: array{value: string, name: string}, person: array{name: string},
     * }
     */
    public function toArray(Request $request): array
    {
        $person = $this->person ?? throw new LogicException('A purchase must reference an existing person.');

        return [
            'id' => (string) $this->id,
            'plan_name' => (string) $this->plan_name,
            'kind' => $this->option($this->kind),
            'price' => (string) $this->price,
            'billing_interval' => $this->billing_interval === null ? null : (string) $this->billing_interval,
            'currency' => $this->option($this->currency),
            'person' => ['name' => $person->name],
        ];
    }

    /** @return array{value: string, name: string} */
    private function option(PlanKind|Currency $option): array
    {
        return $option->toArray();
    }
}
