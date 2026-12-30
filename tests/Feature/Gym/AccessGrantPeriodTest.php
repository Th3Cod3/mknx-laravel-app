<?php

use App\Models\Billing\PaymentReference;
use App\Models\Members\AccessGrant;
use App\Models\Members\Person;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use App\Services\Billing\MollieCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Fake\SequenceMockResponse;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('extends unexpired fixed access after a paid purchase', function () {
    Carbon::setTestNow('2026-10-09 12:00:00');

    try {
        $buyer = User::factory()
            ->create();
        $person = Person::create(['first_name' => 'Member', 'last_name' => 'Student']);
        $plan = Plan::create([
            'name' => '30-day access',
            'kind' => 'fixed',
            'audience' => 'adult',
            'price' => '30.00',
            'currency' => 'EUR',
            'duration_days' => 30,
        ]);
        $first = accessPeriodPurchase($buyer, $person, $plan, 'tr_first');
        $second = accessPeriodPurchase($buyer, $person, $plan, 'tr_second');
        config(['mollie.key' => 'test_1234567890']);
        $this->app->instance(MollieApiClient::class, MollieApiClient::fake([
            GetPaymentRequest::class => new SequenceMockResponse(
                paidAccessCharge('tr_first'),
                paidAccessCharge('tr_second'),
            ),
        ]));
        $service = $this->app->make(MollieCheckoutService::class);

        $service->sync('tr_first');
        $service->sync('tr_second');

        $firstGrant = AccessGrant::query()
            ->where('purchase_id', $first->id)
            ->firstOrFail();
        $secondGrant = AccessGrant::query()
            ->where('purchase_id', $second->id)
            ->firstOrFail();
        $this->assertSame('2026-11-07 23:00:00', $firstGrant->ends_at->toDateTimeString());
        $this->assertTrue($firstGrant->ends_at->equalTo($secondGrant->starts_at));
        $this->assertSame('2026-12-07 23:00:00', $secondGrant->ends_at->toDateTimeString());
        $this->travelTo(Carbon::parse('2026-11-07 22:59:59 UTC'));
        expect(AccessGrant::active()->sole()->id)->toBe($firstGrant->id);
        $this->travelTo(Carbon::parse('2026-11-07 23:00:00 UTC'));
        expect(AccessGrant::active()->sole()->id)->toBe($secondGrant->id);
    } finally {
        Carbon::setTestNow();
    }
});

it('keeps the expiry of each stamp card independent', function () {
    Carbon::setTestNow('2026-02-28 23:30:00');

    try {
        $buyer = User::factory()
            ->create();
        $person = Person::create(['first_name' => 'Member', 'last_name' => 'Student']);
        $plan = Plan::create([
            'name' => 'Single stamp card',
            'kind' => 'stamp_card',
            'audience' => 'adult',
            'price' => '30.00',
            'currency' => 'EUR',
            'duration_days' => 30,
            'visits' => 1,
        ]);
        accessPeriodPurchase($buyer, $person, $plan, 'tr_first');
        accessPeriodPurchase($buyer, $person, $plan, 'tr_second');
        config(['mollie.key' => 'test_1234567890']);
        $this->app->instance(MollieApiClient::class, MollieApiClient::fake([
            GetPaymentRequest::class => new SequenceMockResponse(
                paidAccessCharge('tr_first'),
                paidAccessCharge('tr_second'),
            ),
        ]));
        $service = $this->app->make(MollieCheckoutService::class);

        $service->sync('tr_first');
        $service->sync('tr_second');

        $this->assertSame(
            ['2026-03-30 22:00:00', '2026-03-30 22:00:00'],
            AccessGrant::query()
                ->orderBy('id')
                ->get()
                ->map(fn (AccessGrant $grant) => $grant->ends_at->toDateTimeString())
                ->all(),
        );
    } finally {
        Carbon::setTestNow();
    }
});

function accessPeriodPurchase(User $buyer, Person $person, Plan $plan, string $paymentId): Purchase
{
    $purchase = Purchase::create([
        'buyer_user_id' => $buyer->id,
        'person_id' => $person->id,
        'plan_id' => $plan->id,
        'checkout_token' => (string) Str::uuid(),
        'plan_name' => $plan->name,
        'kind' => $plan->kind,
        'price' => $plan->price,
        'currency' => 'EUR',
        'duration_days' => $plan->duration_days,
        'visits' => $plan->visits,
    ]);
    PaymentReference::create([
        'purchase_id' => $purchase->id, 'provider_resource_id' => $paymentId,
    ]);

    return $purchase;
}

function paidAccessCharge(string $paymentId): MockResponse
{
    return MockResponse::ok([
        'resource' => 'payment',
        'id' => $paymentId,
        'status' => 'paid',
        'paidAt' => now()->toIso8601String(),
        'amount' => ['currency' => 'EUR', 'value' => '30.00'],
    ]);
}
