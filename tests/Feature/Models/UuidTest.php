<?php

namespace Tests\Feature\Models;

use App\Models\ActivityLog\Activity;
use App\Models\Auth\Passkey;
use App\Models\Auth\Permission;
use App\Models\Auth\Role;
use App\Models\Billing\BillingCustomer;
use App\Models\Billing\BillingSubscription;
use App\Models\Billing\PaymentReference;
use App\Models\Members\AccessAdjustment;
use App\Models\Members\AccessGrant;
use App\Models\Members\Guardianship;
use App\Models\Members\Person;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Passkeys\Passkeys;
use Tests\TestCase;

class UuidTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_models_use_uuid_v7_and_package_models_use_integer_keys_with_uuid_references(): void
    {
        $buyer = User::factory()->create();
        $guardian = $buyer->person;
        $this->assertNotNull($guardian);
        $child = Person::create([
            'first_name' => 'Test',
            'last_name' => 'Child',
            'type' => 'child',
        ]);
        $guardian->children()->attach($child);
        $guardianship = Guardianship::query()->firstOrFail();

        $plan = Plan::create([
            'name' => 'Monthly youth membership',
            'kind' => 'recurring',
            'audience' => 'child',
            'price' => '20.00',
            'currency' => 'EUR',
            'billing_interval' => '1 month',
            'terms' => 'Renews monthly.',
            'active' => true,
        ]);
        $purchase = Purchase::create([
            'buyer_user_id' => $buyer->id,
            'person_id' => $child->id,
            'plan_id' => $plan->id,
            'checkout_token' => (string) Str::uuid7(),
            'plan_name' => $plan->name,
            'kind' => $plan->kind,
            'price' => $plan->price,
            'currency' => $plan->currency,
            'billing_interval' => $plan->billing_interval,
            'terms' => $plan->terms,
            'terms_accepted_at' => now(),
            'status' => 'paid',
        ]);
        $customer = BillingCustomer::create([
            'payer_user_id' => $buyer->id,
            'provider_customer_id' => 'cst_uuid',
        ]);
        $subscription = BillingSubscription::create([
            'purchase_id' => $purchase->id,
            'billing_customer_id' => $customer->id,
            'provider_subscription_id' => 'sub_uuid',
            'status' => 'active',
            'billing_owner' => 'laravel',
        ]);
        $payment = PaymentReference::create([
            'purchase_id' => $purchase->id,
            'billing_subscription_id' => $subscription->id,
            'provider_resource_id' => 'tr_uuid',
            'status' => 'paid',
            'confirmed_at' => now(),
        ]);
        $grant = AccessGrant::create([
            'person_id' => $child->id,
            'purchase_id' => $purchase->id,
            'payment_reference_id' => $payment->id,
            'kind' => $purchase->kind,
            'starts_at' => now(),
            'ends_at' => now()->addMonthNoOverflow()->addDay(),
        ]);
        $adjustment = AccessAdjustment::create([
            'access_grant_id' => $grant->id,
            'staff_user_id' => $buyer->id,
            'new_ends_at' => $grant->ends_at,
            'reason' => 'Extend access by one day for a gym closure.',
        ]);

        $permission = Permission::findOrCreate('uuid.test');
        $role = Role::findOrCreate('uuid-test');
        $role->givePermissionTo($permission);
        $buyer->assignRole($role);
        $buyer->givePermissionTo($permission);
        $passkey = $buyer->passkeys()->create([
            'name' => 'Test key',
            'credential_id' => 'credential-uuid',
            'credential' => [],
        ]);
        $activity = activity()->causedBy($buyer)->performedOn($plan)->log('UUID relationship test');
        $this->assertInstanceOf(Activity::class, $activity);
        $this->assertInstanceOf(Permission::class, $permission);
        $this->assertInstanceOf(Role::class, $role);
        $this->assertInstanceOf(Passkey::class, $passkey);

        foreach ([
            $buyer,
            $guardian,
            $child,
            $guardianship,
            $plan,
            $purchase,
            $customer,
            $subscription,
            $payment,
            $grant,
            $adjustment,
        ] as $model) {
            $this->assertTrue(Str::isUuid($model->id, 7), $model::class);
            $this->assertSame('string', $model->getKeyType());
            $this->assertFalse($model->getIncrementing());
            $this->assertSame($model->id, $model->fresh()?->id);
        }

        foreach ([$permission, $role, $passkey, $activity] as $model) {
            $this->assertIsInt($model->id, $model::class);
            $this->assertSame('int', $model->getKeyType());
            $this->assertTrue($model->getIncrementing());
            $this->assertSame($model->id, $model->fresh()?->id);
        }

        $this->assertSame($buyer->id, $passkey->user_id);
        $this->assertSame(Passkey::class, Passkeys::passkeyModel());
        $activity->refresh();
        $this->assertTrue($plan->is($activity->subject));
        $this->assertTrue($buyer->is($activity->causer));
        $this->assertTrue($guardian->children()->firstOrFail()->is($child));
        $this->assertTrue($child->guardians()->sole()->is($guardian));
        $this->assertTrue($child->accessGrants()->sole()->is($grant));
        $this->assertTrue($child->billingSubscriptions()->sole()->is($subscription));
        $this->assertFalse($guardian->billingSubscriptions()->exists());
        $this->assertTrue($purchase->is($grant->purchase));
        $this->assertTrue($subscription->is($purchase->subscription));
        $this->assertTrue($buyer->is($adjustment->staff));
        $purchase->refresh();
        $this->assertTrue($buyer->is($purchase->buyer));
        $this->assertTrue($child->is($purchase->person));
        $this->assertTrue($customer->is($subscription->refresh()->customer));
        $this->assertTrue($subscription->is($payment->refresh()->subscription));
        $this->assertTrue($grant->is($adjustment->refresh()->grant));
        $buyer->refresh();
        $this->assertTrue($buyer->hasPermissionTo($permission));
        $this->assertTrue($buyer->hasRole($role));
    }
}
