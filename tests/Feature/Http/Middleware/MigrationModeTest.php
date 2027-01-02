<?php

use App\Console\Commands\Billing\SyncSubscriptions;
use App\Models\Auth\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\Requests\CancelPaymentRequest;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\Http\Requests\UpdateSubscriptionRequest;
use Mollie\Api\MollieApiClient;
use Tests\TestCase;

uses(TestCase::class, LazilyRefreshDatabase::class);

beforeEach(function () {
    config(['features.migration_mode' => true]);
});

it('keeps normal account access and mail available during migration', function () {
    config(['mail.default' => 'array']);
    $this->get('/login')->assertOk();
    $this->get('/register')->assertOk();
    $this->get('/forgot-password')->assertOk();
    $member = User::factory()->create();
    $this->post('/login', ['email' => $member->email, 'password' => 'password'])->assertRedirect();
    $this->assertAuthenticatedAs($member);
    $this->get('/dashboard')->assertOk();
    $this->get('/membership')->assertOk();
    $this->get(route('wordpress-import.index'))->assertForbidden();
    Mail::raw('Test', fn ($message) => $message->to('member@example.test')->subject('Test'));
    expect(Mail::mailer()->getSymfonyTransport()->messages())->toHaveCount(1);
});

it('leaves live webhook processing to WordPress', function () {
    $this->post('/billing/mollie/webhook', ['id' => 'tr_test'])->assertForbidden();
    $this->assertDatabaseEmpty('webhook_requests');
});

it('allows Mollie reads but blocks subscription changes and payment cancellation', function () {
    $fake = MollieApiClient::fake([
        GetPaymentRequest::class => MockResponse::ok(['resource' => 'payment', 'id' => 'tr_test']),
    ]);
    app()->bind(MollieApiClient::class, fn () => $fake);
    $client = app(MollieApiClient::class);
    $client->send(new GetPaymentRequest('tr_test'));
    expect(fn () => $client->send(new UpdateSubscriptionRequest('cst_test', 'sub_test', description: 'Test')))
        ->toThrow(LogicException::class, 'Migration mode only permits read-only Mollie requests.');
    expect(fn () => $client->send(new CancelPaymentRequest('tr_test')))
        ->toThrow(LogicException::class, 'Migration mode only permits read-only Mollie requests.');
    $fake->assertSentCount(1);
});

it('allows Mollie writes when migration mode is disabled', function () {
    config(['features.migration_mode' => false]);
    $fake = MollieApiClient::fake([
        CancelPaymentRequest::class => MockResponse::ok(['resource' => 'payment', 'id' => 'tr_test']),
    ]);
    app()->bind(MollieApiClient::class, fn () => $fake);
    app(MollieApiClient::class)->send(new CancelPaymentRequest('tr_test'));
    $fake->assertSentCount(1);
});

it('allows verified admins to request a sync and denies other users', function () {
    $url = route('wordpress-import.sync');
    $member = User::factory()->create();
    $this->actingAs($member)->postJson($url)->assertForbidden();
    $admin = User::factory()->unverified()->create();
    $admin->assignRole(Role::findOrCreate('admin'));
    $this->actingAs($admin)->postJson($url)->assertForbidden();
    expect(Cache::has(SyncSubscriptions::REQUESTED))->toBeFalse();
    $admin->markEmailAsVerified();
    $this->actingAs($admin)->get(route('wordpress-import.index'))->assertOk();
    $this->postJson($url)->assertAccepted();
    expect(Cache::has(SyncSubscriptions::REQUESTED))->toBeTrue();
});
