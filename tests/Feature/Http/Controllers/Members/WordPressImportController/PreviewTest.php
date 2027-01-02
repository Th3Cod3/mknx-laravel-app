<?php

use App\Http\Resources\Members\AccessGrantResource;
use App\Models\Auth\Role;
use App\Models\Billing\BillingCustomer;
use App\Models\Members\AccessGrant;
use App\Models\Members\Person;
use App\Models\Members\WordPressRegistration;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function () {
    $admin = User::factory()->create();
    $admin->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($admin);
});

function wordpressPreviewRow(int $id): array
{
    return [
        'id' => $id,
        'source_conflict' => false,
        'email' => "payer{$id}@example.test",
        'first_name' => 'Robin',
        'last_name' => 'Example',
        'customer_id' => "cst_{$id}",
        'created_at' => '2026-03-01 09:00:00',
        'option_id' => 4,
        'plan' => 'Monthly',
        'currency' => 'EUR',
        'price' => '40.00',
        'interval' => '1 month',
        'payments' => [[
            'id' => "tr_{$id}",
            'amount' => '40.00',
            'status' => 'paid',
            'created_at' => '2026-03-01 09:01:00',
        ]],
        'subscription' => null,
    ];
}

function wordpressPreviewUpload(array $rows): array
{
    $json = json_encode(['version' => 1, 'registrations' => $rows], JSON_THROW_ON_ERROR);

    return ['file' => UploadedFile::fake()->createWithContent('members.json', $json)];
}

function wordpressConfirmation(array $rows): array
{
    $preview = test()->postJson(route('wordpress-import.preview'), wordpressPreviewUpload($rows))->assertOk();

    return [...wordpressPreviewUpload($rows), 'confirmation' => $preview->json('confirmation'), 'confirmed' => true];
}

function wordpressActiveRow(int $id): array
{
    $row = wordpressPreviewRow($id);
    $row['subscription'] = [
        'id' => "sub_{$id}",
        'amount' => $row['price'],
        'status' => 'active',
        'created_at' => $row['created_at'],
    ];

    return $row;
}

it('links clear adult memberships once without changing credentials or starting billing', function () {
    Mail::fake();
    Queue::fake();
    Illuminate\Support\Facades\Http::preventStrayRequests();
    $person = Person::factory()->create([
        'first_name' => 'Robin',
        'last_name' => 'Example',
        'email' => 'payer1@example.test',
    ]);
    $user = User::factory()->create(['email' => $person->email, 'person_id' => $person->id]);
    $existing = [...wordpressActiveRow(1), 'phone' => '123456'];
    $new = [...wordpressActiveRow(2), 'birthdate' => '1990-01-02'];
    $payload = wordpressConfirmation([$existing, $new]);
    $store = route('wordpress-import.store');
    $this->postJson($store, $payload)->assertOk()->assertJsonPath('linked', 2);
    $this->postJson($store, $payload)->assertOk()->assertJsonPath('linked', 0);
    $this->postJson($store, wordpressConfirmation([$new]))->assertOk()->assertJsonPath('skipped', 1);
    $this->assertDatabaseCount('users', 3);
    $this->assertDatabaseCount('purchases', 2);
    $this->assertDatabaseCount('payment_references', 2);
    $this->assertDatabaseHas('billing_subscriptions', [
        'provider_subscription_id' => 'sub_1',
        'billing_owner' => 'wordpress',
        'provider_amount' => '40.00',
    ]);
    $this->assertDatabaseHas('purchases', [
        'buyer_user_id' => $user->id,
        'person_id' => $person->id,
        'checkout_id' => null,
        'billing_origin' => 'wordpress',
    ]);
    expect($user->fresh()->password)->toBe($user->password)->and($person->fresh()->phone_number)->toBeNull();
    $this->assertDatabaseCount('access_grants', 2);
    expect(AccessGrant::query()->active()->exists())->toBeFalse();
    Mail::assertNothingSent();
    Queue::assertNothingPushed();
});

it('holds tied subscriptions, children and conflicting profiles while importing reversed payments', function () {
    $person = Person::factory()->create([
        'first_name' => 'Robin',
        'last_name' => 'Example',
        'email' => 'payer5@example.test',
        'birthdate' => '1990-01-02',
    ]);
    User::factory()->create(['email' => $person->email, 'person_id' => $person->id]);
    $reversed = wordpressActiveRow(4);
    $reversed['payments'][] = [...$reversed['payments'][0], 'id' => 'tr_8', 'status' => 'charged_back'];
    $payload = wordpressConfirmation([
        wordpressActiveRow(1),
        [...wordpressActiveRow(2), 'email' => 'payer1@example.test'],
        [...wordpressActiveRow(3), 'option_id' => 5],
        $reversed,
        [...wordpressActiveRow(5), 'birthdate' => '1991-01-02'],
    ]);
    $this->postJson(route('wordpress-import.store'), $payload)->assertOk()->assertJsonPath('linked', 1);
    expect(WordPressRegistration::query()->where('status', 'review')->count())->toBe(4);
    $this->assertDatabaseHas('access_grants', ['access_hold' => 'charged_back']);
    $this->assertDatabaseCount('users', 3);
});

it('combines adjacent adult periods with day-only birthdate differences and holds age conflicts', function () {
    $old = [...wordpressActiveRow(1), 'birthdate' => '1990-04-02'];
    $new = [...wordpressActiveRow(2), 'email' => $old['email'], 'birthdate' => '1990-04-15'];
    $new['subscription']['created_at'] = '2026-04-01 09:00:00';
    $new['payments'][0]['created_at'] = '2026-04-01 09:01:00';
    $adult = [...wordpressActiveRow(3), 'birthdate' => '1985-01-02'];
    $minor = [...wordpressActiveRow(4), 'email' => $adult['email'], 'birthdate' => '2015-01-02'];
    $adult['subscription']['created_at'] = '2026-03-03 09:00:00';
    $payload = wordpressConfirmation([$new, $old, $adult, $minor]);
    $this->postJson(route('wordpress-import.store'), $payload)->assertOk()->assertJsonPath('linked', 2);
    $this->assertDatabaseHas('billing_subscriptions', ['provider_subscription_id' => 'sub_2']);
    $member = Person::query()->where('email', $new['email'])->sole();
    expect($member->birthdate?->toDateString())->toBe($new['birthdate']);
    expect(WordPressRegistration::query()->where('status', 'review')->count())->toBe(2);
    expect(Purchase::query()->where('person_id', $member->id)->count())->toBe(2);
});

it('preserves distinct subscriptions, customers and payments for one returning adult', function () {
    $first = wordpressActiveRow(1);
    $second = [...wordpressActiveRow(2), 'email' => strtoupper($first['email'])];
    $third = [...wordpressActiveRow(3), 'email' => $first['email']];
    $second['subscription']['created_at'] = $second['payments'][0]['created_at'] = '2026-06-01 12:00:00';
    $third['subscription']['created_at'] = $third['payments'][0]['created_at'] = '2026-09-01 12:00:00';
    $third['subscription']['status'] = 'pending';
    foreach (['charged_back', 'refunded', 'failed', 'expired'] as $index => $status) {
        $first['payments'][] = [...$second['payments'][0], 'id' => "tr_other{$index}", 'status' => $status];
    }
    $payload = wordpressConfirmation([$first, $third, $second]);
    $store = route('wordpress-import.store');
    $this->postJson($store, $payload)->assertOk()->assertJsonPath('linked', 3);
    $this->postJson($store, $payload)->assertOk()->assertJsonPath('linked', 0);
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseCount('billing_customers', 3);
    $this->assertDatabaseCount('billing_subscriptions', 3);
    $this->assertDatabaseCount('payment_references', 7);
    $this->assertDatabaseHas('billing_subscriptions', ['provider_subscription_id' => 'sub_3', 'status' => 'pending']);
    expect(Purchase::query()->distinct()->count('buyer_user_id'))->toBe(1);
    expect(Purchase::query()->distinct()->count('person_id'))->toBe(1);
    expect(AccessGrant::query()->active()->exists())->toBeFalse();
});

it('keeps the whole adult group in review when a subscription amount conflicts', function () {
    $first = wordpressActiveRow(1);
    $second = [...wordpressActiveRow(2), 'email' => $first['email']];
    $second['subscription']['amount'] = '39.00';
    $second['payments'][0]['created_at'] = '2026-06-01 09:00:00';
    $payload = wordpressConfirmation([$first, $second]);
    $this->postJson(route('wordpress-import.store'), $payload)->assertOk()->assertJsonPath('linked', 0);
    expect(WordPressRegistration::query()->where('status', 'review')->count())->toBe(2);
    $this->assertDatabaseEmpty('purchases');
});

it('holds every matching subscription when even one paid period overlaps', function () {
    $first = wordpressActiveRow(1);
    $second = [...wordpressActiveRow(2), 'email' => $first['email']];
    $second['subscription']['created_at'] = $second['payments'][0]['created_at'] = '2026-03-31 13:00:00';
    $third = [...wordpressActiveRow(3), 'email' => $first['email']];
    $third['subscription']['created_at'] = $third['payments'][0]['created_at'] = '2026-06-01 13:00:00';
    $payload = wordpressConfirmation([$second, $third, $first]);
    $this->postJson(route('wordpress-import.store'), $payload)->assertOk()->assertJsonPath('linked', 0);
    expect(WordPressRegistration::query()->where('reason', 'like', 'Paid periods overlap%')->count())->toBe(3);
    $this->assertDatabaseEmpty('purchases');
});

it('reconstructs held periods without granting access or changing the subscription', function () {
    $this->travelTo('2026-03-15 12:00:00');
    $row = wordpressActiveRow(1);
    foreach (['charged_back', 'refunded', 'pending', 'failed'] as $index => $status) {
        $row['payments'][] = [...$row['payments'][0], 'id' => "tr_extra{$index}", 'status' => $status];
    }
    $payload = wordpressConfirmation([$row]);
    $store = route('wordpress-import.store');
    $this->postJson($store, $payload)->assertOk()->assertJsonPath('linked', 1);
    $this->postJson($store, $payload)->assertOk()->assertJsonPath('linked', 0);
    $this->assertDatabaseHas('billing_subscriptions', ['status' => 'active', 'billing_owner' => 'wordpress']);
    $this->assertDatabaseCount('payment_references', 5);
    $this->assertDatabaseCount('access_grants', 4);
    expect(AccessGrant::query()->active()->exists())->toBeFalse();
    $statuses = fn () => AccessGrant::query()
        ->with(['person', 'purchase'])
        ->get()
        ->map(fn ($grant) => AccessGrantResource::make($grant)->resolve()['status'])
        ->all();
    expect($statuses())->toEqualCanonicalizing([
        'charged_back',
        'refunded',
        'pending_verification',
        'pending_verification',
    ]);
    $this->travelTo('2026-04-02 12:00:00');
    expect($statuses())->toEqualCanonicalizing([
        'charged_back',
        'refunded',
        'expired',
        'expired',
    ]);
});

it('preserves older chargebacks when a later paid adult membership passes the remaining checks', function () {
    $row = wordpressActiveRow(1);
    $row['payments'][] = [
        ...$row['payments'][0],
        'id' => 'tr_old',
        'created_at' => '2026-02-01 09:00:00',
        'status' => 'charged_back',
    ];
    $this->postJson(route('wordpress-import.store'), wordpressConfirmation([$row]))
        ->assertOk()
        ->assertJsonPath('linked', 1);
    $this->assertDatabaseHas('payment_references', ['provider_resource_id' => 'tr_old', 'status' => 'charged_back']);
    $this->assertDatabaseHas('access_grants', ['access_hold' => 'charged_back']);
    expect(AccessGrant::query()->active()->exists())->toBeFalse();
});

it('archives validated registrations privately once across retries and overlapping exports', function () {
    $child = [...wordpressPreviewRow(1), 'option_id' => 5];
    $failed = wordpressPreviewRow(2);
    $failed['payments'][0]['status'] = 'expired';
    $payload = wordpressConfirmation([$child, $failed]);
    $store = route('wordpress-import.store');
    $this->assertDatabaseEmpty('wordpress_registrations');
    $this->postJson($store, $payload)->assertOk()->assertJsonPath('inserted', 2)->assertDontSee('Robin');
    $this->postJson($store, $payload)->assertOk()->assertJsonPath('skipped', 2);
    $this->assertDatabaseHas('activity_log', ['log_name' => 'wordpress-import', 'causer_id' => requiredAuthUser()->id]);
    $this->postJson($store, wordpressConfirmation([$child]))->assertOk()->assertJsonPath('inserted', 0);
    $saved = WordPressRegistration::query()->where('registration_id', 1)->sole();
    expect($saved->source_data->first_name)->toBe('Robin')
        ->and($saved->getRawOriginal('source_data'))->not->toContain('Robin')
        ->and($saved->toArray())->not->toHaveKey('source_data');
    $this->assertDatabaseHas('wordpress_registrations', ['registration_id' => 2, 'status' => 'incomplete']);
    $this->assertDatabaseEmpty('purchases');
    $this->assertDatabaseCount('users', 1);

    $changed = wordpressConfirmation([$failed, [...$child, 'first_name' => 'Changed'], wordpressPreviewRow(3)]);
    $this->postJson($store, $changed)->assertUnprocessable();
    $this->assertDatabaseHas('wordpress_registrations', ['registration_id' => 1, 'imported_by' => requiredAuthUser()->id]);
    $this->assertDatabaseCount('wordpress_registrations', 2);
});

it('requires a current explicit confirmation from the same administrator for the exact file', function () {
    $payload = wordpressConfirmation([wordpressPreviewRow(1)]);
    $store = route('wordpress-import.store');
    $this->postJson($store, [...$payload, 'confirmed' => false])->assertUnprocessable();
    $this->postJson($store, [...$payload, ...wordpressPreviewUpload([wordpressPreviewRow(2)])])->assertUnprocessable();
    $other = User::factory()->create();
    $other->assignRole('admin');
    $this->actingAs($other)->postJson($store, $payload)->assertUnprocessable();
    $this->assertDatabaseEmpty('wordpress_registrations');
});

it('rejects invalid rows, repeated registration IDs and stale assessments atomically', function () {
    $row = wordpressPreviewRow(1);
    $store = route('wordpress-import.store');
    $this->postJson($store, wordpressConfirmation([$row, null]))->assertUnprocessable();
    $this->postJson($store, wordpressConfirmation([$row, $row]))->assertUnprocessable();
    $payload = wordpressConfirmation([$row]);
    User::factory()->create(['email' => $row['email']]);
    $this->postJson($store, $payload)->assertUnprocessable();
    $this->assertDatabaseEmpty('wordpress_registrations');
});

it('compares registrations without exposing member data, contacting payers or creating purchases', function () {
    $person = Person::factory()->create([
        'email' => 'payer2@example.test',
        'first_name' => 'Robin',
        'last_name' => 'Example',
    ]);
    User::factory()->create(['email' => $person->email, 'person_id' => $person->id]);
    Mail::fake();
    Queue::fake();
    $upload = wordpressPreviewUpload([
        wordpressPreviewRow(1),
        wordpressPreviewRow(2),
        [...wordpressPreviewRow(3), 'option_id' => 5],
        [...wordpressPreviewRow(4), 'price' => 40.12],
        [...wordpressPreviewRow(5), 'payments' => wordpressPreviewRow(6)['payments']],
        wordpressPreviewRow(6),
        [...wordpressPreviewRow(7), 'subscription' => ['id' => 'invalid']],
        [...wordpressPreviewRow(8), 'password' => 'unexpected'],
    ]);

    $this->postJson(route('wordpress-import.preview'), $upload)
        ->assertOk()
        ->assertJsonPath('counts', [
            'new' => 1,
            'matched' => 1,
            'unchanged' => 0,
            'incomplete' => 0,
            'review' => 3,
            'invalid' => 3,
        ])
        ->assertJsonPath('rows.1.status', 'matched')
        ->assertJsonPath('rows.4.status', 'review')
        ->assertJsonPath('rows.4.reason', 'Duplicate payment ID in this file.')
        ->assertJsonPath('rows.5.status', 'review')
        ->assertDontSee('payer2')
        ->assertDontSee('Robin')
        ->assertDontSee('tr_6');

    $this->assertDatabaseCount('people', 2);
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseEmpty('purchases');
    $this->assertDatabaseEmpty('access_grants');
    Mail::assertNothingSent();
    Queue::assertNothingPushed();
});

it('excludes incomplete attempts from payer and child identity matching', function () {
    $paid = wordpressPreviewRow(1);
    $rows = [$paid];
    foreach (['expired', 'cancelled', 'canceled', 'failed'] as $index => $status) {
        $attempt = wordpressPreviewRow($index + 2);
        $attempt['email'] = $paid['email'];
        $attempt['first_name'] = 'Different';
        $attempt['option_id'] = $index % 2 === 0 ? 5 : 4;
        $attempt['payments'][0]['status'] = $status;
        $rows[] = $attempt;
    }

    $this->postJson(route('wordpress-import.preview'), wordpressPreviewUpload($rows))
        ->assertOk()
        ->assertJsonPath('rows.0.status', 'new')
        ->assertJsonPath('counts.incomplete', 4)
        ->assertJsonPath('counts.review', 0);
});

it('keeps unresolved payments and pending subscriptions in review', function () {
    $rows = [];
    foreach (['open', 'pending', 'authorized', 'refunded', 'charged_back'] as $index => $status) {
        $row = wordpressPreviewRow($index + 1);
        $row['payments'][0]['status'] = $status;
        $rows[] = $row;
    }
    $rows[] = [...wordpressPreviewRow(6), 'payments' => []];
    $pending = wordpressPreviewRow(7);
    $pending['subscription'] = [
        'id' => 'sub_7',
        'amount' => '40.00',
        'status' => 'pending',
        'created_at' => $pending['created_at'],
    ];
    $rows[] = $pending;

    $this->postJson(route('wordpress-import.preview'), wordpressPreviewUpload($rows))
        ->assertOk()
        ->assertJsonPath('counts.review', count($rows))
        ->assertJsonPath('counts.incomplete', 0);
});

it('preserves paid retries and flags duplicate payment IDs even on incomplete attempts', function () {
    $paid = wordpressPreviewRow(1);
    $failed = wordpressPreviewRow(2);
    $failed['payments'][0]['status'] = 'failed';
    $paid['payments'][] = $failed['payments'][0];
    $duplicate = [...wordpressPreviewRow(3), 'payments' => $failed['payments']];

    $this->postJson(route('wordpress-import.preview'), wordpressPreviewUpload([$paid]))
        ->assertOk()
        ->assertJsonPath('rows.0.status', 'new');
    $this->postJson(route('wordpress-import.preview'), wordpressPreviewUpload([$failed, $duplicate]))
        ->assertOk()
        ->assertJsonPath('counts.review', 2);
});

function wordpressPreviewPurchase(): Purchase
{
    $person = Person::factory()->create([
        'email' => 'payer1@example.test',
        'first_name' => 'Robin',
        'last_name' => 'Example',
    ]);
    $user = User::factory()->create(['person_id' => $person->id, 'email' => $person->email]);
    $plan = Plan::create([
        'name' => 'Monthly',
        'price' => '40.00',
        'kind' => 'recurring',
        'audience' => 'adult',
        'currency' => 'EUR',
        'billing_interval' => '1 month',
    ]);
    $purchase = Purchase::create([
        'checkout_token' => 'wordpress-registration-1',
        'buyer_user_id' => $user->id,
        'person_id' => $person->id,
        'plan_id' => $plan->id,
        'plan_name' => $plan->name,
        'price' => '40.00',
        'currency' => 'EUR',
        'kind' => 'recurring',
        'billing_interval' => '1 month',
        'status' => 'paid',
    ]);
    BillingCustomer::create(['payer_user_id' => $user->id, 'provider_customer_id' => 'cst_1']);
    $purchase->payments()->create(['provider_resource_id' => 'tr_1', 'status' => 'paid']);

    return $purchase;
}

it('distinguishes existing registration references from conflicts', function () {
    wordpressPreviewPurchase();
    $this->postJson(route('wordpress-import.preview'), wordpressPreviewUpload([wordpressPreviewRow(1)]))
        ->assertOk()->assertJsonPath('counts.unchanged', 1);
    $other = [...wordpressPreviewRow(2), 'payments' => wordpressPreviewRow(1)['payments']];
    $this->postJson(route('wordpress-import.preview'), wordpressPreviewUpload([$other]))
        ->assertOk()->assertJsonPath('counts.review', 1);
    $this->assertDatabaseCount('purchases', 1);
});

it('checks the stored subscription terms and customer before reporting unchanged', function (array $changes, string $status) {
    $purchase = wordpressPreviewPurchase();
    $customer = BillingCustomer::query()->sole();
    if (isset($changes['billing_customer_id'])) {
        $customer = BillingCustomer::create([
            'payer_user_id' => User::factory()->create()->id,
            'provider_customer_id' => 'cst_other',
        ]);
    }
    $purchase->subscription()->create([
        'provider_subscription_id' => 'sub_1',
        'status' => 'active',
        'provider_amount' => '40.00',
        'provider_currency' => 'EUR',
        'provider_interval' => '1 month',
        ...$changes,
        'billing_customer_id' => $customer->id,
    ]);
    $row = wordpressPreviewRow(1);
    $row['subscription'] = [
        'id' => 'sub_1',
        'status' => 'active',
        'amount' => '40.00',
        'created_at' => $row['created_at'],
    ];

    $response = $this->postJson(route('wordpress-import.preview'), wordpressPreviewUpload([$row]))
        ->assertOk()
        ->assertJsonPath('rows.0.status', $status);
    if ($status === 'review') {
        $field = isset($changes['billing_customer_id']) ? 'customer' : str_replace('provider_', '', array_key_first($changes));
        $response->assertJsonPath('rows.0.reason', "Stored subscription details are missing or differ: {$field}.");
    }
})->with([
    'matching details' => [[], 'unchanged'],
    'different amount' => [['provider_amount' => '25.00'], 'review'],
    'missing amount' => [['provider_amount' => null], 'review'],
    'different currency' => [['provider_currency' => 'USD'], 'review'],
    'different interval' => [['provider_interval' => '2 months'], 'review'],
    'different customer' => [['billing_customer_id' => 'other'], 'review'],
]);

it('flags a matching payer with a different Mollie customer ID', function () {
    wordpressPreviewPurchase();
    $row = [...wordpressPreviewRow(2), 'email' => 'payer1@example.test'];

    $this->postJson(route('wordpress-import.preview'), wordpressPreviewUpload([$row]))
        ->assertOk()
        ->assertJsonPath('rows.0.status', 'review');
});

it('explains conflicting payer names without disclosing either name or email', function () {
    $rows = [
        wordpressPreviewRow(1),
        [...wordpressPreviewRow(2), 'email' => 'PAYER1@example.test', 'first_name' => 'Casey'],
    ];

    $this->postJson(route('wordpress-import.preview'), wordpressPreviewUpload($rows))
        ->assertOk()
        ->assertJsonPath('counts.review', 2)
        ->assertJsonPath('rows.0.reason', 'The same email is associated with different names in this file.')
        ->assertDontSee('Casey')
        ->assertDontSee('Robin')
        ->assertDontSee('example.test');
});

it('retains duplicate references from invalid rows in either order', function (string $reference) {
    $row = wordpressPreviewRow(1);
    $row['subscription'] = [
        'id' => 'sub_1',
        'status' => 'active',
        'amount' => '40.00',
        'created_at' => $row['created_at'],
    ];
    $invalid = [...wordpressPreviewRow(2), $reference => $row[$reference], 'price' => 40];

    foreach ([[$row, $invalid], [$invalid, $row]] as $index => $rows) {
        $this->postJson(route('wordpress-import.preview'), wordpressPreviewUpload($rows))
            ->assertOk()
            ->assertJsonPath("rows.{$index}.status", 'review')
            ->assertJsonPath('counts.invalid', 1);
    }
})->with(['id', 'payments', 'subscription']);

it('rejects malformed, unsupported and empty exports', function (string $contents) {
    $this->postJson(route('wordpress-import.preview'), [
        'file' => UploadedFile::fake()->createWithContent('members.json', $contents),
    ])->assertUnprocessable()->assertJsonValidationErrors('file');
})->with(['{', '{"version":2,"registrations":[{}]}', '{"version":1,"registrations":[]}', 'null']);

it('rejects oversized uploads before reading the file', function () {
    $this->postJson(route('wordpress-import.preview'), [
        'file' => UploadedFile::fake()->create('oversized.json', 2049),
    ])->assertUnprocessable()->assertJsonValidationErrors('file');
});
