<?php

use App\Models\Auth\Permission;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\PaymentReference;
use App\Models\Members\AccessGrant;
use App\Models\Members\Person;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use App\Services\Billing\MollieCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Fake\SequenceMockResponse;
use Mollie\Api\Http\Requests\CreateSubscriptionRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('preserves the plan selection through registration', function () {
    $plan = workflowPlan('stamp_card', 'adult');
    $this->get(route('checkout.start', ['plan_id' => $plan->id]))
        ->assertRedirect(route('register'))
        ->assertSessionHas('url.intended', route('checkout.create', ['plan_id' => $plan->id]));

    $this->post(route('register.store'), [
        'first_name' => 'New',
        'last_name' => 'buyer',
        'email' => 'new@example.org',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])
        ->assertRedirect(route('checkout.create', ['plan_id' => $plan->id], false));

    $this->assertDatabaseHas('people', ['first_name' => 'New', 'last_name' => 'buyer', 'email' => 'new@example.org']);
});

it('lets an existing buyer log in or skip the account step', function () {
    $plan = workflowPlan('stamp_card', 'adult');
    $buyer = User::factory()
        ->create();
    $checkoutUrl = route('checkout.create', ['plan_id' => $plan->id]);

    $this->get(route('checkout.start', ['plan_id' => $plan->id]))
        ->assertRedirect(route('register'));
    $this->get(route('login'))
        ->assertOk();
    $this->post(route('login.store'), ['email' => $buyer->email, 'password' => 'password'])
        ->assertRedirect($checkoutUrl);

    $this->get(route('checkout.start', ['plan_id' => $plan->id]))
        ->assertRedirect($checkoutUrl);
    $this->get($checkoutUrl)
        ->assertOk();
});

it('lets a guardian buy for multiple children without merging matching emails', function () {
    $guardian = User::factory()
        ->create();
    $existing = Person::create([
        'first_name' => 'Other',
        'last_name' => 'child',
        'email' => 'child@example.org',
        'type' => 'child',
    ]);
    $plan = workflowPlan('recurring', 'child');

    $this->actingAs($guardian)
        ->post(route('checkout.store'), [
            'terms_signature' => $plan->fresh()
                ->termsSignature(),
            'plan_id' => $plan->id,
            'checkout_token' => (string) Str::uuid(),
            'name' => 'Guardian',
            'accepted_terms' => true,
            'children' => [
                ['first_name' => 'First', 'last_name' => 'child', 'email' => 'child@example.org'],
                ['first_name' => 'Second', 'last_name' => 'child', 'email' => 'second@example.org'],
            ],
        ])
        ->assertRedirect();

    $this->assertDatabaseCount('purchases', 2);
    $this->assertDatabaseCount('guardianships', 2);
    $this->assertDatabaseHas('people', ['id' => $existing->id, 'first_name' => 'Other', 'last_name' => 'child']);
    $this->assertDatabaseHas('people', [
        'first_name' => 'First',
        'last_name' => 'child',
        'email' => 'child@example.org',
        'identity_review_status' => 'pending',
    ]);
    $this->assertNotNull(
        Person::where('first_name', 'First')
            ->where('last_name', 'child')
            ->firstOrFail()->provisional_email,
    );
});

it('prevents a guardian from selecting another family’s child', function () {
    $buyer = User::factory()
        ->create();
    $stranger = Person::create(['first_name' => 'Unknown', 'last_name' => 'child', 'type' => 'child']);
    $plan = workflowPlan('recurring', 'child');

    $this->actingAs($buyer)
        ->post(route('checkout.store'), [
            'terms_signature' => $plan->fresh()
                ->termsSignature(),
            'plan_id' => $plan->id,
            'checkout_token' => (string) Str::uuid(),
            'name' => 'Buyer',
            'accepted_terms' => true,
            'children' => [['id' => $stranger->id]],
        ])
        ->assertNotFound();

    $this->assertDatabaseCount('purchases', 0);
});

it('restricts and logs plan changes', function () {
    $member = User::factory()->create();
    $admin = User::factory()->create();
    Permission::findOrCreate('plan.create');
    Permission::findOrCreate('plan.update');
    $admin->givePermissionTo(['plan.create', 'plan.update']);

    $input = [
        'name' => 'Kids',
        'kind' => 'recurring',
        'audience' => 'child',
        'price' => '25.00',
        'billing_interval' => '1 month',
        'active' => true,
        'terms' => 'Monthly billing; cancellation by contacting staff.',
    ];
    $this->actingAs($member)->post(route('plans.store'), $input)->assertForbidden();
    $this->actingAs($admin)->post(route('plans.store'), $input)->assertRedirect();
    $plan = Plan::query()->firstOrFail();
    $this->actingAs($member)->put(route('plans.update', $plan), $input)->assertForbidden();
    $this->actingAs($admin)->put(route('plans.update', $plan), [...$input, 'price' => '26.00'])
        ->assertRedirect();
    $this->assertSame('26.00', $plan->fresh()->price);
    $this->assertDatabaseHas('activity_log', ['subject_type' => Plan::class, 'subject_id' => $plan->id]);
});

it('grants access once for a confirmed matching payment', function () {
    $user = User::factory()
        ->create();
    $person = Person::create([
        'first_name' => 'Buyer',
        'last_name' => 'Member',
        'email' => $user->email,
        'type' => 'member',
    ]);
    $user->update(['person_id' => $person->id]);
    $plan = workflowPlan('stamp_card', 'adult');
    $purchase = Purchase::create([
        'buyer_user_id' => $user->id,
        'person_id' => $person->id,
        'plan_id' => $plan->id,
        'checkout_token' => (string) Str::uuid(),
        'plan_name' => $plan->name,
        'kind' => 'stamp_card',
        'price' => '20.15',
        'currency' => 'EUR',
        'duration_days' => 60,
        'visits' => 1,
    ]);
    PaymentReference::create([
        'purchase_id' => $purchase->id,
        'provider' => 'mollie',
        'resource_type' => 'payment',
        'provider_resource_id' => 'tr_test',
        'status' => 'open',
    ]);

    config(['mollie.key' => 'test_1234567890']);
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => MockResponse::ok([
            'resource' => 'payment',
            'id' => 'tr_test',
            'status' => 'paid',
            'paidAt' => now()->toIso8601String(),
            'amount' => ['currency' => 'EUR', 'value' => '20.15'],
        ]),
    ], true);
    $this->app->instance(MollieApiClient::class, $client);

    $service = $this->app->make(MollieCheckoutService::class);
    $service->sync('tr_test');
    $this->assertDatabaseHas('payment_references', ['provider_resource_id' => 'tr_test', 'status' => 'paid']);
    $service->sync('tr_test');

    $this->assertSame('paid', $purchase->fresh()->status);
    $this->assertSame(
        1,
        AccessGrant::query()
            ->count(),
    );
    $this->assertSame(
        1,
        AccessGrant::query()
            ->firstOrFail()->remaining_visits,
    );
});

it('grants one period for a confirmed first payment even on replay', function () {
    $this->travelTo(
        now()->setDate(2027, 1, 15)
            ->setTime(9, 0),
    );
    $user = User::factory()
        ->create();
    $person = Person::create([
        'first_name' => 'Buyer',
        'last_name' => 'Member',
        'email' => $user->email,
        'type' => 'member',
    ]);
    $user->update(['person_id' => $person->id]);
    $plan = workflowPlan('recurring', 'adult');
    $purchase = Purchase::create([
        'buyer_user_id' => $user->id,
        'person_id' => $person->id,
        'plan_id' => $plan->id,
        'checkout_token' => (string) Str::uuid(),
        'plan_name' => $plan->name,
        'kind' => 'recurring',
        'price' => '20.00',
        'currency' => 'EUR',
        'billing_interval' => '1 month',
    ]);
    BillingCustomer::create(['payer_user_id' => $user->id, 'provider_customer_id' => 'cst_test']);
    PaymentReference::create([
        'purchase_id' => $purchase->id,
        'provider' => 'mollie',
        'resource_type' => 'payment',
        'provider_resource_id' => 'tr_first',
        'status' => 'open',
    ]);
    $first = MockResponse::ok([
        'resource' => 'payment',
        'id' => 'tr_first',
        'status' => 'paid',
        'paidAt' => now()->toIso8601String(),
        'customerId' => 'cst_test',
        'amount' => ['currency' => 'EUR', 'value' => '20.00'],
    ]);
    config(['mollie.key' => 'test_1234567890']);
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => new SequenceMockResponse($first, $first),
        CreateSubscriptionRequest::class => MockResponse::created([
            'resource' => 'subscription', 'id' => 'sub_test', 'status' => 'active',
        ]),
    ]);
    $this->app->instance(MollieApiClient::class, $client);
    $service = $this->app->make(MollieCheckoutService::class);

    $service->sync('tr_first');
    $service->sync('tr_first');

    $this->assertDatabaseHas('billing_subscriptions', ['provider_subscription_id' => 'sub_test']);
    $this->assertSame(
        1,
        AccessGrant::query()
            ->count(),
    );
    $this->assertSame(
        1,
        PaymentReference::query()
            ->whereNotNull('confirmed_at')
            ->count(),
    );
    $this->assertDatabaseHas('access_grants', [
        'purchase_id' => $purchase->id, 'starts_at' => '2027-01-15 09:00:00', 'ends_at' => '2027-02-14 23:00:00',
    ]);
    $client->assertSentCount(3);
});

it('withholds access for pending payments and incorrect amounts', function () {
    $user = User::factory()
        ->create();
    $person = Person::create(['first_name' => 'Buyer', 'last_name' => 'Member', 'type' => 'member']);
    $plan = workflowPlan('stamp_card', 'adult');
    $purchase = Purchase::create([
        'buyer_user_id' => $user->id,
        'person_id' => $person->id,
        'plan_id' => $plan->id,
        'checkout_token' => (string) Str::uuid(),
        'plan_name' => $plan->name,
        'kind' => 'stamp_card',
        'price' => '20.00',
        'currency' => 'EUR',
        'duration_days' => 60,
        'visits' => 1,
    ]);
    PaymentReference::create(['purchase_id' => $purchase->id, 'provider_resource_id' => 'tr_unpaid']);
    config(['mollie.key' => 'test_1234567890']);
    $client = MollieApiClient::fake([
        GetPaymentRequest::class => new SequenceMockResponse(
            MockResponse::ok([
                'resource' => 'payment',
                'id' => 'tr_unpaid',
                'status' => 'open',
                'amount' => ['currency' => 'EUR', 'value' => '20.00'],
            ]),
            MockResponse::ok([
                'resource' => 'payment',
                'id' => 'tr_unpaid',
                'status' => 'paid',
                'paidAt' => now()->toIso8601String(),
                'amount' => ['currency' => 'EUR', 'value' => '1.00'],
            ]),
        ),
    ]);
    $this->app->instance(MollieApiClient::class, $client);

    $this->app->make(MollieCheckoutService::class)
        ->sync('tr_unpaid');
    $this->app->make(MollieCheckoutService::class)
        ->sync('tr_unpaid');

    $this->assertSame(
        0,
        AccessGrant::query()
            ->count(),
    );
    $this->assertSame('pending', $purchase->fresh()->status);
});

function workflowPlan(string $kind, string $audience): Plan
{
    return Plan::create([
        'name' => 'Test plan',
        'kind' => $kind,
        'audience' => $audience,
        'price' => '20.00',
        'currency' => 'EUR',
        'active' => true,
        'billing_interval' => $kind === 'recurring' ? '1 month' : null,
        'duration_days' => $kind === 'stamp_card' ? 60 : null,
        'visits' => $kind === 'stamp_card' ? 1 : null,
    ]);
}
