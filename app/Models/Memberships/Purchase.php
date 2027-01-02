<?php

namespace App\Models\Memberships;

use App\Enums\Billing\Currency;
use App\Enums\Memberships\PlanKind;
use App\Models\Billing\BillingSubscription;
use App\Models\Billing\PaymentReference;
use App\Models\Members\Person;
use App\Models\User;
use App\Services\Memberships\BillingInterval;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class Purchase extends Model
{
    use HasUuids;
    use LogsActivity;

    protected $fillable = [
        'buyer_user_id',
        'person_id',
        'plan_id',
        'checkout_id',
        'checkout_position',
        'checkout_token',
        'plan_name',
        'terms',
        'terms_accepted_at',
        'kind',
        'price',
        'currency',
        'billing_interval',
        'billing_origin',
        'duration_days',
        'visits',
        'weekly_limit',
        'status',
    ];

    protected $attributes = ['billing_origin' => 'laravel'];

    public function isLaravelCheckout(): bool
    {
        return $this->billing_origin === 'laravel';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status'])->logOnlyDirty();
    }

    /** @return BelongsTo<User, $this> */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_user_id');
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /** @return BelongsTo<Checkout, $this> */
    public function checkout(): BelongsTo
    {
        return $this->belongsTo(Checkout::class);
    }

    public function buyerCheckoutId(): ?string
    {
        return $this->checkout?->buyer_user_id === $this->buyer_user_id ? $this->checkout_id : null;
    }

    /** @return HasMany<PaymentReference, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(PaymentReference::class);
    }

    /** @return HasOne<BillingSubscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(BillingSubscription::class);
    }

    /** @return Attribute<BillingInterval|null, never> */
    protected function interval(): Attribute
    {
        return Attribute::get(fn (): ?BillingInterval => BillingInterval::parse($this->billing_interval))
            ->withoutObjectCaching();
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'kind' => PlanKind::class,
            'currency' => Currency::class,
        ];
    }
}
