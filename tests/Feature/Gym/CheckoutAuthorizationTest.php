<?php

use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;
use App\Models\Members\Person;
use App\Models\Memberships\Checkout;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use App\Services\Billing\MollieCheckoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('allows only published plans to be selected or purchased', function () {
    $public = checkoutAuthorizationPlan('Available', true);
    $hidden = checkoutAuthorizationPlan('Draft', false);

    $this->get(route('membership'))
        ->assertInertia(fn (Assert $page) => $page->component('memberships/Membership'));
    $this->get(route('membership', ['category' => 'stamp_card']))
        ->assertInertia(
            fn (Assert $page) => $page->component('memberships/MembershipOptions')
                ->where('category', 'stamp_card')
                ->has('plans.data', 1)
                ->where('plans.data.0.id', $public->id)
                ->where('plans.data.0.kind', ['value' => 'stamp_card', 'name' => 'Stamp card'])
                ->missing('plans.data.0.created_at'),
        );
    $this->get(route('checkout.start', ['plan_id' => $hidden->id]))
        ->assertNotFound();

    $user = User::factory()
        ->create();
    $this->actingAs($user)
        ->get(route('checkout.create', ['plan_id' => $hidden->id]))
        ->assertNotFound();
    $this->actingAs($user)
        ->post(route('checkout.store'), [
            'plan_id' => $hidden->id,
            'terms_signature' => $hidden->fresh()
                ->termsSignature(),
            'checkout_token' => (string) Str::uuid(),
            'name' => $user->name,
            'accepted_terms' => true,
        ])
        ->assertSessionHasErrors('plan_id');

    $this->assertDatabaseCount('purchases', 0);
});

it('keeps child plans separate from adult stamp cards and subscriptions', function () {
    $stampCard = checkoutAuthorizationPlan('Single stamp card', true);
    $sharedPass = checkoutAuthorizationPlan('Open visit', true);
    $sharedPass->update(['audience' => 'all', 'price' => '25.00']);
    $subscription = checkoutAuthorizationPlan('Monthly membership', true);
    $subscription->update(['kind' => 'recurring', 'visits' => null, 'billing_interval' => '1 month']);
    $fixed = checkoutAuthorizationPlan('Fixed membership', true);
    $fixed->update(['kind' => 'fixed', 'visits' => null, 'price' => '30.00']);
    $kids = checkoutAuthorizationPlan('Kids stamp card', true);
    $kids->update(['audience' => 'child']);

    $this->get(route('membership', ['category' => 'stamp_card']))
        ->assertInertia(
            fn (Assert $page) => $page->component('memberships/MembershipOptions')
                ->has('plans.data', 2)
                ->where('plans.data.0.id', $stampCard->id)
                ->where('plans.data.1.id', $sharedPass->id),
        );
    $this->get(route('membership', ['category' => 'subscription']))
        ->assertInertia(
            fn (Assert $page) => $page->component('memberships/MembershipOptions')
                ->has('plans.data', 2)
                ->where('plans.data.0.id', $subscription->id)
                ->where('plans.data.1.id', $fixed->id),
        );
    $this->get(route('membership', ['category' => 'kids']))
        ->assertInertia(
            fn (Assert $page) => $page->component('memberships/MembershipOptions')
                ->has('plans.data', 1)
                ->where('plans.data.0.id', $kids->id),
        );
    $this->get(route('membership', ['category' => 'unknown']))
        ->assertNotFound();
});

it('requires checkout terms and snapshots the server price', function () {
    $this->mock(MollieCheckoutService::class)
        ->shouldReceive('start')
        ->once()
        ->andReturn('https://www.mollie.com/checkout/test');
    $plan = checkoutAuthorizationPlan('One visit', true);
    $plan->update(['price' => '20.15']);
    $user = User::factory()
        ->create();
    $input = [
        'plan_id' => $plan->id,
        'checkout_token' => (string) Str::uuid(),
        'price' => '0.01',
        'terms_signature' => $plan->fresh()
            ->termsSignature(),
        'terms' => 'Forged terms',
    ];

    $this->actingAs($user)
        ->post(route('checkout.store'), $input)
        ->assertSessionHasErrors('accepted_terms');
    $this->assertDatabaseCount('purchases', 0);

    $this->actingAs($user)
        ->post(route('checkout.store'), [...$input, 'accepted_terms' => true])
        ->assertRedirect();

    $purchase = Purchase::query()
        ->firstOrFail();
    $this->assertSame('20.15', $purchase->price);
    $this->assertSame('One-time purchase', $purchase->terms);
    $this->assertNotNull($purchase->terms_accepted_at);
    $plan->update(['price' => '30.00', 'terms' => 'New terms']);
    $this->assertSame('20.15', $purchase->fresh()->price);
    $this->assertSame('One-time purchase', $purchase->terms);
});

it('renders checkout terms as Markdown without raw HTML or unsafe links', function () {
    $plan = checkoutAuthorizationPlan('One visit', true);
    $terms = "## Payment\n\n**Monthly** <img src=x onerror=alert(1)> [link](javascript:alert(1))";
    $plan->update(['terms' => $terms]);

    $this->actingAs(User::factory()
        ->create())
        ->get(route('checkout.create', ['plan_id' => $plan->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('plan.terms', $terms)
            ->where('termsHtml', fn (string $html) => str_contains($html, '<h2>Payment</h2>')
                && str_contains($html, '<strong>Monthly</strong>')
                && !str_contains($html, 'onerror')
                && !str_contains($html, 'javascript:')));
});

it('uses the linked member name and account email at checkout', function () {
    $plan = checkoutAuthorizationPlan('One visit', true);
    $buyer = User::factory()
        ->create();
    $child = Person::create(['first_name' => 'Test', 'last_name' => 'Child', 'type' => 'child']);
    $buyer->person->children()
        ->attach($child);

    $this->actingAs($buyer)
        ->get(route('checkout.create', ['plan_id' => $plan->id]))
        ->assertInertia(
            fn (Assert $page) => $page->component('memberships/Checkout')
                ->where('guardian.name', $buyer->name)
                ->where('guardian.email', $buyer->email)
                ->where('plan.currency', ['value' => 'EUR', 'name' => 'EUR'])
                ->where('children.data.0.id', $child->id)
                ->missing('children.data.0.pivot')
                ->missing('plan.updated_at'),
        );
});

it('prevents checkout from overwriting the buyer name or account email', function () {
    $this->mock(MollieCheckoutService::class)
        ->shouldReceive('start')
        ->once()
        ->andReturn('https://www.mollie.com/checkout/test');
    $plan = checkoutAuthorizationPlan('One visit', true);
    $buyer = User::factory()
        ->create();
    $name = $buyer->person->name;
    $email = $buyer->email;

    $this->actingAs($buyer)
        ->post(route('checkout.store'), [
            'plan_id' => $plan->id,
            'checkout_token' => (string) Str::uuid(),
            'accepted_terms' => true,
            'name' => 'Forged name',
            'terms_signature' => $plan->fresh()
                ->termsSignature(),
            'first_name' => 'Forged',
            'last_name' => 'Name',
            'email' => 'forged@example.org',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $this->assertSame($name, $buyer->person->fresh()->name);
    $this->assertSame($email, $buyer->fresh()->email);
    $this->assertSame(
        $email,
        Purchase::query()
            ->firstOrFail()->buyer->email,
    );
});

it('accepts an empty children array for adult checkout', function () {
    $this->mock(MollieCheckoutService::class)
        ->shouldReceive('start')
        ->twice()
        ->andReturn('https://www.mollie.com/checkout/test');
    $buyer = User::factory()
        ->create();
    foreach ([PlanKind::Recurring, PlanKind::StampCard] as $kind) {
        $plan = checkoutAuthorizationPlan($kind->value, true);
        $plan->update(['kind' => $kind, 'billing_interval' => '1 month']);

        $this->actingAs($buyer)
            ->post(route('checkout.store'), [
                'terms_signature' => $plan->fresh()
                    ->termsSignature(),
                'plan_id' => $plan->id,
                'checkout_token' => (string) Str::uuid(),
                'accepted_terms' => true,
                'children' => [],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();
    }

    $this->assertDatabaseCount('people', 1);
    $this->assertDatabaseCount('purchases', 2);
    $this->assertSame(
        2,
        Purchase::query()
            ->where('person_id', $buyer->person_id)
            ->count(),
    );
});

it('requires at least one child for kids checkout', function () {
    $plan = checkoutAuthorizationPlan('Kids', true);
    $plan->update(['audience' => Audience::Child]);
    $buyer = User::factory()
        ->create();

    $this->actingAs($buyer)
        ->post(route('checkout.store'), [
            'plan_id' => $plan->id,
            'terms_signature' => $plan->fresh()
                ->termsSignature(),
            'checkout_token' => (string) Str::uuid(),
            'accepted_terms' => true,
            'children' => [],
        ])
        ->assertSessionHasErrors('children');

    $this->assertDatabaseCount('purchases', 0);
});

it('opens payment for one child and skips payment on a paid retry', function () {
    $this->mock(MollieCheckoutService::class)
        ->shouldReceive('start')
        ->once()
        ->andReturn('https://www.mollie.com/checkout/child');
    $plan = checkoutAuthorizationPlan('Kids', true);
    $plan->update(['audience' => Audience::Child]);
    $buyer = User::factory()
        ->create();
    $input = [
        'plan_id' => $plan->id,
        'checkout_token' => (string) Str::uuid(),
        'accepted_terms' => true,
        'children' => [['first_name' => 'Test', 'last_name' => 'Child']],
        'terms_signature' => $plan->fresh()
            ->termsSignature(),
    ];

    $this->actingAs($buyer)
        ->post(route('checkout.store'), $input, ['X-Inertia' => 'true'])
        ->assertConflict()
        ->assertHeader('X-Inertia-Location', 'https://www.mollie.com/checkout/child');

    $purchase = Purchase::query()
        ->firstOrFail();
    $purchase->update(['status' => 'paid']);
    $this->post(route('checkout.store'), $input)
        ->assertRedirect(route('checkout.return', [$purchase->checkout_id, $purchase]));
    $this->assertDatabaseCount('purchases', 1);
    $this->assertDatabaseCount('people', 2);
});

it('keeps a separate payment step for multiple children', function () {
    $this->mock(MollieCheckoutService::class)
        ->shouldNotReceive('start');
    $plan = checkoutAuthorizationPlan('Kids', true);
    $plan->update(['audience' => Audience::Child]);
    $buyer = User::factory()
        ->create();

    $response = $this->actingAs($buyer)
        ->post(route('checkout.store'), [
            'terms_signature' => $plan->fresh()
                ->termsSignature(),
            'plan_id' => $plan->id,
            'checkout_token' => (string) Str::uuid(),
            'accepted_terms' => true,
            'children' => [
                ['first_name' => 'First', 'last_name' => 'Child'],
                ['first_name' => 'Second', 'last_name' => 'Child'],
            ],
        ]);

    $purchase = Purchase::query()
        ->firstOrFail();
    $response->assertRedirect(route('checkout.pay', [Checkout::sole()->id, $purchase]));
    $this->assertDatabaseCount('purchases', 2);
    $this->assertDatabaseCount('people', 3);

    $this->get(route('checkout.pay', [$purchase->checkout_id, $purchase]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('billing/Payment')
            ->where('purchase.person.name', $purchase->person->name)
            ->missing('purchase.checkout_token')
            ->missing('purchase.person.email'));
});

it('returns payment setup errors to checkout and reuses the purchase on retry', function () {
    config(['mollie.key' => null]);
    $plan = checkoutAuthorizationPlan('One visit', true);
    $buyer = User::factory()
        ->create();
    $checkoutUrl = route('checkout.create', ['plan_id' => $plan->id]);
    $input = [
        'terms_signature' => $plan->fresh()
            ->termsSignature(),
        'plan_id' => $plan->id,
        'checkout_token' => (string) Str::uuid(),
        'accepted_terms' => true,
    ];

    $this->actingAs($buyer)
        ->from($checkoutUrl)
        ->post(route('checkout.store'), $input)
        ->assertRedirect($checkoutUrl)
        ->assertSessionHasErrors('payment');

    $this->mock(MollieCheckoutService::class)
        ->shouldReceive('start')
        ->once()
        ->andReturn('https://www.mollie.com/checkout/retry');
    $this->post(route('checkout.store'), $input, ['X-Inertia' => 'true'])
        ->assertConflict()
        ->assertHeader('X-Inertia-Location', 'https://www.mollie.com/checkout/retry');
    $this->assertDatabaseCount('purchases', 1);
});

it('rejects null or blank names for new children', function () {
    $plan = checkoutAuthorizationPlan('Kids', true);
    $plan->update(['audience' => 'child']);
    $buyer = User::factory()
        ->create();

    foreach (['first_name', 'last_name'] as $field) {
        foreach ([
            'missing',
            null,
            '',
            '   ',
        ] as $value) {
            $child = ['first_name' => 'Test', 'last_name' => 'Child'];
            if ($value === 'missing') {
                unset($child[$field]);
            } else {
                $child[$field] = $value;
            }

            $this->actingAs($buyer)
                ->post(route('checkout.store'), [
                    'plan_id' => $plan->id,
                    'checkout_token' => (string) Str::uuid(),
                    'accepted_terms' => true,
                    'children' => [$child],
                    'terms_signature' => $plan->fresh()
                        ->termsSignature(),
                ])
                ->assertSessionHasErrors("children.0.{$field}");
        }
    }

    $this->assertDatabaseCount('people', 1);
    $this->assertDatabaseCount('purchases', 0);
});

it('prevents another buyer from paying or reconciling a purchase', function () {
    $buyer = User::factory()
        ->create();
    $stranger = User::factory()
        ->create();
    $person = Person::create(['first_name' => 'Buyer', 'last_name' => 'Member']);
    $plan = checkoutAuthorizationPlan('One visit', true);
    $purchase = Purchase::create([
        'buyer_user_id' => $buyer->id,
        'person_id' => $person->id,
        'plan_id' => $plan->id,
        'checkout_token' => (string) Str::uuid(),
        'plan_name' => $plan->name,
        'kind' => 'stamp_card',
        'price' => $plan->price,
        'currency' => 'EUR',
    ]);

    createOriginalCheckout($purchase);
    $this->actingAs($stranger)
        ->get(route('checkout.pay', [$purchase->checkout_id, $purchase]))
        ->assertForbidden();
    $this->actingAs($stranger)
        ->post(route('checkout.begin', [$purchase->checkout_id, $purchase]))
        ->assertForbidden();
    $this->actingAs($stranger)
        ->get(route('checkout.return', [$purchase->checkout_id, $purchase]))
        ->assertForbidden();
    $this->assertDatabaseCount('payment_references', 0);
});

function checkoutAuthorizationPlan(string $name, bool $active): Plan
{
    return Plan::create([
        'name' => $name,
        'terms' => 'One-time purchase',
        'kind' => 'stamp_card',
        'audience' => 'adult',
        'price' => '20.00',
        'currency' => 'EUR',
        'duration_days' => 60,
        'visits' => 1,
        'active' => $active,
    ]);
}
