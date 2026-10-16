<?php

namespace App\Models\Billing;

use App\Models\Memberships\Purchase;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentReference extends Model
{
    use HasUuids;

    protected $fillable = [
        'purchase_id',
        'billing_subscription_id',
        'provider',
        'resource_type',
        'provider_resource_id',
        'checkout_url',
        'status',
        'confirmed_at',
    ];

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }

    /** @return BelongsTo<BillingSubscription, $this> */
    public function subscription(): BelongsTo
    {
        return $this->belongsTo(BillingSubscription::class, 'billing_subscription_id');
    }

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
        ];
    }
}
