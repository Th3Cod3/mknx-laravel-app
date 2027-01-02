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

it('rechecks saved recovery candidates before linking', function () {
    $row = wordpressActiveRow(1);
    $row['payments'][0]['status'] = 'charged_back';
    $row['payments'][] = [...wordpressActiveRow(2)['payments'][0], 'created_at' => '2026-04-01 09:01:00'];
    $saved = WordPressRegistration::query()->create([
        'registration_id' => 1,
        'source_data' => $row,
        'imported_by' => requiredAuthUser()->id,
        'status' => 'review',
        'reason' => 'Check reversed payments.',
    ]);
    $list = route('wordpress-import.registrations');
    $this->getJson($list)->assertOk()->assertJsonPath('recoverable.0', $saved->id);
    $input = ['action' => 'recover', 'notes' => 'Latest paid', 'rows' => [['id' => $saved->id, 'revision' => 1]]];
    $this->patchJson(route('wordpress-import.bulk'), $input)->assertOk()->assertJsonPath('saved', 1);
    $this->patchJson(route('wordpress-import.bulk'), $input)->assertUnprocessable();
    $this->getJson($list)->assertOk()->assertJsonCount(0, 'recoverable');
    expect(AccessGrant::query()->active()->exists())->toBeFalse();
});

it('keeps both subscriptions on the selected adult after verifying a middle name', function () {
    $first = wordpressActiveRow(1);
    $later = [...wordpressActiveRow(2), 'email' => $first['email'], 'first_name' => 'Robin Lee'];
    $later['birthdate'] = '1990-04-02';
    $later['created_at'] = '2026-07-01 09:00:00';
    $later['subscription']['created_at'] = $later['payments'][0]['created_at'] = $later['created_at'];
    $this->postJson(route('wordpress-import.store'), wordpressConfirmation([$first, $later]))
        ->assertOk()
        ->assertJsonPath('linked', 0);
    $rows = WordPressRegistration::query()->get()->keyBy('registration_id');
    $input = [
        'verified' => true,
        'notes' => 'Confirmed middle name and separate payment periods',
        'rows' => [
            ['id' => $rows[1]->id, 'revision' => 1, 'action' => 'same_person'],
            ['id' => $rows[2]->id, 'revision' => 1, 'action' => 'link'],
        ],
    ];
    $url = route('wordpress-import.payer');
    $this->patchJson($url, [...$input, 'verified' => false])->assertUnprocessable();
    $this->patchJson($url, $input)->assertOk()->assertJsonPath('saved', 2);
    $this->patchJson($url, $input)->assertUnprocessable();
    $buyer = User::query()->where('email', $first['email'])->sole();
    expect($buyer->person->first_name)->toBe('Robin Lee');
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseEmpty('guardianships');
    $this->assertDatabaseCount('billing_customers', 2);
    $this->assertDatabaseCount('billing_subscriptions', 2);
    $this->assertDatabaseCount('payment_references', 2);
    foreach ($rows as $id => $row) {
        $purchase = $row->fresh()->purchase_id;
        $this->assertDatabaseHas('purchases', [
            'id' => $purchase,
            'person_id' => $buyer->person_id,
            'buyer_user_id' => $buyer->id,
        ]);
        $this->assertDatabaseHas('billing_subscriptions', [
            'purchase_id' => $purchase,
            'provider_subscription_id' => "sub_{$id}",
        ]);
        $this->assertDatabaseHas('payment_references', [
            'purchase_id' => $purchase,
            'provider_resource_id' => "tr_{$id}",
        ]);
    }
    expect(AccessGrant::query()->active()->exists())->toBeFalse();
});

it('rolls back conflicting same-person links', function (string $name, string $date) {
    $first = wordpressActiveRow(1);
    $second = [...wordpressActiveRow(2), 'email' => $first['email'], 'first_name' => $name];
    $second['payments'][0]['created_at'] = $date;
    $this->postJson(route('wordpress-import.store'), wordpressConfirmation([$first, $second]))->assertOk();
    $rows = WordPressRegistration::query()->get()->keyBy('registration_id');
    $this->patchJson(route('wordpress-import.payer'), [
        'verified' => true,
        'notes' => 'Check both registrations',
        'rows' => [
            ['id' => $rows[1]->id, 'revision' => 1, 'action' => 'link'],
            ['id' => $rows[2]->id, 'revision' => 1, 'action' => 'same_person'],
        ],
    ])->assertUnprocessable();
    $this->assertDatabaseEmpty('purchases');
    $this->assertDatabaseCount('users', 1);
    expect(WordPressRegistration::query()->where('status', 'review')->count())->toBe(2);
})->with([
    'overlap' => ['Robin Lee', '2026-03-10 09:00:00'],
    'different first name' => ['Sam', '2026-07-01 09:00:00'],
]);

it('keeps the payer and source dates after acknowledging a conflicting adult record', function () {
    $payer = [...wordpressActiveRow(1), 'birthdate' => '1985-01-02'];
    $older = [...wordpressActiveRow(2), 'email' => $payer['email'], 'birthdate' => '2015-01-02'];
    $older['payments'][0]['created_at'] = '2026-02-01 09:00:00';
    $later = [...wordpressActiveRow(3), 'email' => $payer['email']];
    $later['payments'][0]['created_at'] = '2026-04-01 09:00:00';
    $this->postJson(route('wordpress-import.store'), wordpressConfirmation([$older, $payer, $later]))
        ->assertOk()
        ->assertJsonPath('linked', 0);
    $rows = WordPressRegistration::query()->get()->keyBy('registration_id');
    $url = route('wordpress-import.payer');
    $input = [
        'verified' => true,
        'rows' => [
            ['id' => $rows[2]->id, 'revision' => 1, 'action' => 'same_person'],
            ['id' => $rows[1]->id, 'revision' => 1, 'action' => 'link'],
            ['id' => $rows[3]->id, 'revision' => 1, 'action' => 'same_person'],
        ],
    ];
    $warning = 'Registration #2: the birthdate differs and the recorded age was under 18 at registration.';
    $this->patchJson($url, $input)
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['rows.0.acknowledged' => $warning]);
    $this->assertDatabaseEmpty('purchases');
    $this->assertDatabaseCount('users', 1);
    $input['rows'][2]['acknowledged'] = true;
    $this->patchJson($url, $input)->assertUnprocessable()->assertJsonValidationErrors('rows.0.acknowledged');
    $input['rows'][0]['acknowledged'] = true;
    $this->patchJson($url, $input)->assertOk()->assertJsonPath('saved', 3);
    $person = Person::query()->where('email', $payer['email'])->sole();
    expect($person->birthdate?->toDateString())->toBe($payer['birthdate'])
        ->and($rows[2]->fresh()->source_data->birthdate)->toBe($older['birthdate'])
        ->and(Purchase::query()->where('person_id', $person->id)->count())->toBe(3);
    $this->assertDatabaseEmpty('guardianships');
    $this->getJson(route('wordpress-import.details', $rows[2]))
        ->assertOk()
        ->assertJsonCount(1, 'history')
        ->assertJsonPath('history.0.notes', "Acknowledged: {$warning} Kept the payer’s profile.");
});

it('keeps adults paid for by one buyer independent of the buyer and each other', function () {
    $payer = wordpressActiveRow(1);
    $second = [...wordpressActiveRow(2), 'email' => $payer['email'], 'first_name' => 'Sam'];
    $third = [...wordpressActiveRow(3), 'email' => $payer['email'], 'first_name' => 'Alex'];
    $third['birthdate'] = '1994-02-01';
    $this->postJson(route('wordpress-import.store'), wordpressConfirmation([$second, $third, $payer]))->assertOk();
    $rows = WordPressRegistration::query()->get()->keyBy('registration_id');
    $url = route('wordpress-import.payer');
    $input = [
        'verified' => true,
        'notes' => 'Verified three adults with one payer',
        'rows' => [
            ['id' => $rows[2]->id, 'revision' => 1, 'action' => 'paid_for_adult'],
            ['id' => $rows[3]->id, 'revision' => 1, 'action' => 'paid_for_adult'],
        ],
    ];
    $this->patchJson($url, $input)->assertUnprocessable();
    $input['rows'][] = ['id' => $rows[1]->id, 'revision' => 1, 'action' => 'link'];
    $this->patchJson($url, [...$input, 'verified' => false])->assertUnprocessable();
    $this->patchJson($url, $input)->assertOk()->assertJsonPath('saved', 3);
    $this->patchJson($url, $input)->assertUnprocessable();
    $buyer = User::query()->where('email', $payer['email'])->sole();
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseEmpty('guardianships');
    expect(Purchase::query()->where('buyer_user_id', $buyer->id)->distinct()->count('person_id'))->toBe(3);
    foreach ([$second, $third] as $source) {
        $registration = $rows[$source['id']]->fresh();
        $member = Person::query()->findOrFail($registration->person_id);
        expect($member->type)->toBe('member')
            ->and($member->first_name)->toBe($source['first_name'])
            ->and($member->birthdate?->toDateString())->toBe($source['birthdate'] ?? null)
            ->and($member->email)->toBeNull()
            ->and($member->phone_number)->toBeNull()
            ->and($member->user)->toBeNull()
            ->and($registration->status)->toBe('resolved');
        $this->assertDatabaseHas('purchases', [
            'id' => $registration->purchase_id,
            'buyer_user_id' => $buyer->id,
            'person_id' => $member->id,
        ]);
        $this->assertDatabaseHas('access_grants', [
            'person_id' => $member->id,
            'access_hold' => 'pending_verification',
        ]);
        $this->getJson(route('wordpress-import.details', $registration))
            ->assertOk()
            ->assertJsonPath('history.0.action', 'paid_for_adult')
            ->assertJsonCount(0, 'children');
    }
});

it('lets an existing payer cover a remaining adult without granting profile access', function () {
    $row = wordpressActiveRow(1);
    $person = Person::factory()->create(['first_name' => 'Jamie', 'email' => $row['email']]);
    $buyer = User::factory()->create(['person_id' => $person->id, 'email' => $row['email']]);
    $this->postJson(route('wordpress-import.store'), wordpressConfirmation([$row]))
        ->assertOk()
        ->assertJsonPath('linked', 0);
    $registration = WordPressRegistration::query()->sole();
    $this->getJson(route('wordpress-import.details', $registration))
        ->assertOk()
        ->assertJsonPath('payer', $person->name)
        ->assertJsonCount(0, 'peers');
    $this->patchJson(route('wordpress-import.payer'), [
        'verified' => true,
        'notes' => 'Both adults confirmed the arrangement',
        'rows' => [['id' => $registration->id, 'revision' => 1, 'action' => 'paid_for_adult']],
    ])->assertOk()->assertJsonPath('saved', 1);
    $purchase = Purchase::query()->sole();
    expect($purchase->buyer_user_id)->toBe($buyer->id)
        ->and($purchase->person_id)->not->toBe($person->id)
        ->and($buyer->can('view', $purchase->person))->toBeFalse()
        ->and($person->children()->exists())->toBeFalse();
});

it('rejects child, minor and duplicate adult decisions atomically', function (array $changes) {
    $payer = wordpressActiveRow(1);
    $other = [...wordpressActiveRow(2), 'email' => $payer['email'], ...$changes];
    $this->postJson(route('wordpress-import.store'), wordpressConfirmation([$payer, $other]))->assertOk();
    $rows = WordPressRegistration::query()->get()->keyBy('registration_id');
    $this->patchJson(route('wordpress-import.payer'), [
        'verified' => true,
        'notes' => 'Check registration',
        'rows' => [
            ['id' => $rows[1]->id, 'revision' => 1, 'action' => 'link'],
            ['id' => $rows[2]->id, 'revision' => 1, 'action' => 'paid_for_adult'],
        ],
    ])->assertUnprocessable();
    $this->assertDatabaseEmpty('purchases');
    $this->assertDatabaseEmpty('guardianships');
    expect(WordPressRegistration::query()->where('status', 'review')->count())->toBe(2);
})->with([
    'child plan' => [['first_name' => 'Sam', 'option_id' => 5]],
    'known minor' => [['first_name' => 'Sam', 'birthdate' => '2016-01-01']],
    'same adult' => [[]],
]);

it('confirms one payer group atomically with separate choices and explicit child verification', function () {
    $adult = wordpressActiveRow(1);
    $child = [
        ...wordpressActiveRow(2),
        'email' => strtoupper($adult['email']),
        'option_id' => 5,
        'birthdate' => '2017-01-02',
        'first_name' => 'Sam',
    ];
    $other = [...wordpressActiveRow(3), 'option_id' => 5];
    $this->postJson(route('wordpress-import.store'), wordpressConfirmation([$child, $adult, $other]))->assertOk();
    $rows = WordPressRegistration::query()->get()->keyBy('registration_id');
    $this->getJson(route('wordpress-import.details', $rows[1]))
        ->assertOk()
        ->assertJsonCount(1, 'peers')
        ->assertJsonPath('peers.0.record.id', 2);
    $url = route('wordpress-import.payer');
    $input = [
        'verified' => true,
        'guardian_first_name' => 'Robin',
        'guardian_last_name' => 'Example',
        'notes' => 'Family confirmed',
        'rows' => [
            ['id' => $rows[2]->id, 'revision' => 1, 'action' => 'link'],
            ['id' => $rows[1]->id, 'revision' => 1, 'action' => 'link'],
        ],
    ];
    $this->patchJson($url, $input)->assertUnprocessable();
    $input['rows'][0]['child'] = 'new';
    $this->patchJson($url, [...$input, 'verified' => false])->assertUnprocessable();
    $mixed = $input;
    $mixed['rows'][0]['id'] = $rows[3]->id;
    $this->patchJson($url, $mixed)->assertUnprocessable();
    $this->assertDatabaseEmpty('purchases');
    $this->patchJson($url, $input)->assertOk()->assertJsonPath('saved', 2);
    $this->patchJson($url, $input)->assertUnprocessable();
    $this->assertDatabaseCount('guardianships', 1);
    $this->assertDatabaseCount('purchases', 2);
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseHas('wordpress_registrations', ['registration_id' => 3, 'status' => 'review']);
    expect(AccessGrant::query()->active()->exists())->toBeFalse();
    $this->actingAs(User::factory()->create())->patchJson($url, $input)->assertForbidden();
});

it('records reversible decisions and rejects stale or unauthorized changes', function () {
    $child = [...wordpressActiveRow(1), 'option_id' => 5];
    $child['payments'][] = [...$child['payments'][0], 'id' => 'tr_2', 'status' => 'charged_back'];
    $payload = wordpressConfirmation([$child]);
    $this->postJson(route('wordpress-import.store'), $payload)->assertOk();
    $row = WordPressRegistration::query()->sole();
    $list = route('wordpress-import.registrations');
    $details = route('wordpress-import.details', $row);
    $resolve = route('wordpress-import.resolve', $row);
    $this->getJson($list)
        ->assertOk()
        ->assertJsonPath('data.0.paid_count', 1)
        ->assertJsonPath('data.0.payment_count', 2)
        ->assertJsonMissingPath('data.0.record')
        ->assertDontSee('tr_1');
    $decision = ['revision' => 1, 'action' => 'duplicate', 'notes' => 'Possible sibling'];
    $this->patchJson($resolve, [...$decision, 'notes' => str_repeat('x', 1001)])->assertUnprocessable();
    $this->patchJson($resolve, $decision)->assertOk();
    $this->getJson($details)
        ->assertOk()
        ->assertJsonPath('data.record.payments.0.id', 'tr_1')
        ->assertJsonPath('history.0.notes', $decision['notes'])
        ->assertJsonPath('data.status', 'duplicate');
    $this->patchJson($resolve, [...$decision, 'action' => 'reopen'])->assertUnprocessable();
    $this->patchJson($resolve, ['revision' => 2, 'action' => 'reopen'])->assertOk();
    $this->getJson($details)->assertOk()->assertJsonCount(2, 'history')->assertJsonPath('history.0.notes', '');
    $this->assertDatabaseHas('wordpress_registrations', ['status' => 'review', 'revision' => 3]);
    $this->assertDatabaseMissing('wordpress_registrations', ['notes' => $decision['notes']]);
    $other = User::factory()->create();
    $this->actingAs($other)->getJson($list)->assertForbidden();
    $this->getJson($details)->assertForbidden();
    $this->patchJson($resolve, $decision)->assertForbidden();
    $other->assignRole('admin');
    $this->withSession([App\Services\Auth\ImpersonationService::SESSION_KEY => $other->id]);
    $this->getJson($list)->assertForbidden();
    $this->getJson($details)->assertForbidden();
    $this->patchJson($resolve, $decision)->assertForbidden();
});

it('applies non-linking bulk decisions to current review rows atomically', function (string $notes) {
    $payload = wordpressConfirmation([
        [...wordpressActiveRow(1), 'option_id' => 5],
        [...wordpressActiveRow(2), 'option_id' => 5],
        wordpressActiveRow(3),
    ]);
    $this->postJson(route('wordpress-import.store'), $payload)->assertOk();
    $rows = WordPressRegistration::query()->orderBy('registration_id')->get(['id', 'revision'])->toArray();
    $bulk = route('wordpress-import.bulk');
    $input = ['action' => 'historical', 'notes' => $notes, 'rows' => array_slice($rows, 0, 2)];
    $this->patchJson($bulk, [...$input, 'action' => 'link'])->assertUnprocessable();
    $this->patchJson($bulk, [...$input, 'rows' => $rows])->assertUnprocessable();
    $this->patchJson($bulk, [...$input, 'notes' => str_repeat('x', 1001)])->assertUnprocessable();
    $this->assertDatabaseMissing('wordpress_registrations', ['status' => 'historical']);
    $this->patchJson($bulk, $input)->assertOk()->assertJsonPath('saved', 2);
    $this->patchJson($bulk, $input)->assertUnprocessable();
    foreach ($input['rows'] as $row) {
        $this->assertDatabaseHas('wordpress_registrations', [
            'id' => $row['id'],
            'status' => 'historical',
            'resolved_by' => requiredAuthUser()->id,
        ]);
        $this->getJson(route('wordpress-import.details', $row['id']))
            ->assertOk()
            ->assertJsonPath('history.0.notes', $input['notes']);
    }
    $this->assertDatabaseCount('purchases', 1);
    $this->actingAs(User::factory()->create())->patchJson($bulk, $input)->assertForbidden();
})->with(['Previous season', '']);

it('links verified family members to one payer without duplicating a child or transferring billing', function () {
    $adult = wordpressActiveRow(1);
    $child = [
        ...wordpressActiveRow(2),
        'email' => $adult['email'],
        'option_id' => 5,
        'birthdate' => '2017-01-02',
        'first_name' => 'Sam',
    ];
    $another = [...$child, 'id' => 3, 'customer_id' => 'cst_3', 'payments' => wordpressActiveRow(3)['payments'],
        'subscription' => wordpressActiveRow(3)['subscription']];
    $payload = wordpressConfirmation([$adult, $child, $another]);
    $this->postJson(route('wordpress-import.store'), $payload)->assertOk()->assertJsonPath('linked', 0);
    $rows = WordPressRegistration::query()->get()->keyBy('registration_id');
    $decision = [
        'revision' => 1,
        'action' => 'link',
        'notes' => 'Identity verified in person',
        'verified' => true,
    ];
    $this->patchJson(route('wordpress-import.resolve', $rows[1]), $decision)->assertOk();
    $link = route('wordpress-import.resolve', $rows[2]);
    $this->patchJson($link, $decision)->assertUnprocessable();
    $guardian = [...$decision, 'guardian_first_name' => 'Robin', 'guardian_last_name' => 'Example', 'child' => 'new'];
    $this->patchJson($link, [...$guardian, 'verified' => false])->assertUnprocessable();
    $this->patchJson($link, [...$guardian, 'guardian_first_name' => 'Wrong'])->assertUnprocessable();
    $this->patchJson($link, $guardian)->assertOk();
    $this->patchJson($link, $guardian)->assertUnprocessable();
    $other = route('wordpress-import.resolve', $rows[3]);
    $this->patchJson($other, $guardian)->assertUnprocessable();
    $this->patchJson($other, [...$guardian, 'child' => $rows[1]->fresh()->person_id])->assertUnprocessable();
    $this->assertDatabaseCount('users', 2);
    $this->assertDatabaseCount('guardianships', 1);
    $this->assertDatabaseCount('billing_customers', 2);
    $this->assertDatabaseCount('purchases', 2);
    $this->assertDatabaseCount('access_grants', 2);
    expect(AccessGrant::query()->active()->exists())->toBeFalse();
    $this->assertDatabaseHas('purchases', [
        'buyer_user_id' => $rows[1]->fresh()->payer_user_id,
        'person_id' => $rows[2]->fresh()->person_id,
        'billing_origin' => 'wordpress',
    ]);
});

it('refreshes archived billing during coexistence without replacing identities or verified payments', function () {
    config(['features.migration_mode' => true]);
    $store = route('wordpress-import.store');
    $row = wordpressActiveRow(1);
    $this->postJson($store, wordpressConfirmation([$row]))->assertOk();
    $saved = WordPressRegistration::query()->sole();
    $row['payments'][0]['status'] = 'charged_back';
    $row['payments'][] = [...wordpressActiveRow(2)['payments'][0], 'created_at' => '2026-04-01 09:00:00'];
    $row['subscription']['status'] = 'canceled';
    $this->postJson($store, wordpressConfirmation([$row, wordpressActiveRow(3)]))
        ->assertOk()
        ->assertJsonPath('refreshed', 1)
        ->assertJsonPath('inserted', 1);
    expect($saved->fresh()->purchase_id)->toBe($saved->purchase_id);
    expect($saved->fresh()->source_data->payments)->toHaveCount(2);
    $this->assertDatabaseHas('payment_references', ['provider_resource_id' => 'tr_1', 'status' => 'paid']);
    $this->assertDatabaseCount('purchases', 2);
    $this->postJson($store, wordpressConfirmation([[...$row, 'first_name' => 'Changed']]))->assertUnprocessable();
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
