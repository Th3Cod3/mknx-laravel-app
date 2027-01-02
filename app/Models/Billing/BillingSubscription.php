<?php

namespace App\Models\Billing;

use App\Enums\Billing\SubscriptionCreationStatus;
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
        'billing_origin',
        'billing_owner',
        'provider_amount',
        'provider_currency',
        'provider_interval',
        'provider_next_payment_date',
        'provider_synced_at',
        'creation_status',
        'creation_start_date',
        'creation_started_at',
        'creation_attempts',
        'last_attempt_at',
        'next_retry_at',
        'errors',
    ];

    protected $hidden = [
        'creation_status',
        'creation_start_date',
        'creation_started_at',
        'creation_attempts',
        'last_attempt_at',
        'next_retry_at',
        'errors',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly([
            'status',
            'billing_owner',
            'provider_amount',
            'provider_currency',
            'provider_interval',
            'provider_next_payment_date',
        ])->logOnlyDirty()->dontLogEmptyChanges();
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

    protected function casts(): array
    {
        return [
            'provider_amount' => 'decimal:2',
            'provider_next_payment_date' => 'immutable_date',
            'provider_synced_at' => 'immutable_datetime',
            'creation_status' => SubscriptionCreationStatus::class,
            'creation_start_date' => 'immutable_date',
            'creation_started_at' => 'immutable_datetime',
            'creation_attempts' => 'integer',
            'errors' => 'array',
            'last_attempt_at' => 'immutable_datetime',
            'next_retry_at' => 'immutable_datetime',
        ];
    }
}
