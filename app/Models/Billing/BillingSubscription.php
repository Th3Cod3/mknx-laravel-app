<?php

namespace App\Models\Billing;

use App\Models\Memberships\Purchase;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class BillingSubscription extends Model
{
    use HasUuids;
    use LogsActivity;

    protected $fillable = [
        'purchase_id',
        'billing_customer_id',
        'provider_subscription_id',
        'status',
        'billing_owner',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'billing_owner'])->logOnlyDirty();
    }

    /** @return BelongsTo<BillingCustomer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(BillingCustomer::class, 'billing_customer_id');
    }

    /** @return BelongsTo<Purchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }
}
