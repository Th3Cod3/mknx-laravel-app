<?php

use App\Models\Billing\BillingCustomer;
use App\Models\Billing\BillingSubscription;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('subscription sync fields remain null until supplied and preserve money and dates', function (): void {
    $buyer = User::factory()->create();
    $plan = Plan::create([
        'name' => 'Monthly',
        'kind' => 'recurring',
        'audience' => 'adult',
        'price' => '40.00',
        'currency' => 'EUR',
        'billing_interval' => '1 month',
    ]);
    $purchase = Purchase::create([
        'buyer_user_id' => $buyer->id,
        'person_id' => $buyer->person_id,
        'plan_id' => $plan->id,
        'checkout_token' => (string) Str::uuid7(),
        'plan_name' => $plan->name,
        'kind' => $plan->kind,
        'price' => $plan->price,
        'currency' => $plan->currency,
        'billing_interval' => $plan->billing_interval,
    ]);
    $customer = BillingCustomer::create([
        'payer_user_id' => $buyer->id,
        'provider_customer_id' => 'cst_sync',
    ]);
    $subscription = BillingSubscription::create([
        'purchase_id' => $purchase->id,
        'billing_customer_id' => $customer->id,
    ])->refresh();

    expect($subscription->provider_amount)->toBeNull()
        ->and($subscription->provider_currency)->toBeNull()
        ->and($subscription->provider_interval)->toBeNull()
        ->and($subscription->provider_next_payment_date)->toBeNull()
        ->and($subscription->provider_synced_at)->toBeNull();

    $subscription->update([
        'provider_amount' => '39.10',
        'provider_currency' => 'EUR',
        'provider_interval' => '1 month',
        'provider_next_payment_date' => '2027-01-15',
        'provider_synced_at' => '2026-12-15 12:34:56',
    ]);
    $subscription->refresh();

    expect($subscription->provider_amount)->toBe('39.10')
        ->and($subscription->provider_currency)->toBe('EUR')
        ->and($subscription->provider_interval)->toBe('1 month')
        ->and($subscription->provider_next_payment_date)->toBeInstanceOf(CarbonImmutable::class)
        ->and($subscription->provider_next_payment_date?->toDateString())->toBe('2027-01-15')
        ->and($subscription->provider_synced_at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($subscription->provider_synced_at?->toDateTimeString())->toBe('2026-12-15 12:34:56');
});
