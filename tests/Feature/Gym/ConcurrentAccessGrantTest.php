<?php

use App\Models\Members\AccessGrant;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use App\Services\Billing\MollieCheckoutService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mollie\Api\Fake\MockResponse;
use Mollie\Api\Http\Requests\GetPaymentRequest;
use Mollie\Api\MollieApiClient;
use Tests\TestCase;

$sharedDatabase = in_array(getenv('DB_CONNECTION'), ['mysql', 'mariadb'], true);
uses(TestCase::class);
if ($sharedDatabase) {
    uses(DatabaseTruncation::class);

    // Force the next RefreshDatabase test to rebuild without our committed fixtures.
    afterEach(function (): void {
        RefreshDatabaseState::$migrated = false;
    });
}

it('serializes two paid fixed-duration purchases for the same member', function () {
    $buyer = User::factory()
        ->create();
    $plan = Plan::create([
        'name' => '30 days',
        'kind' => 'fixed',
        'audience' => 'adult',
        'price' => '30.00',
        'currency' => 'EUR',
        'duration_days' => 30,
    ]);
    $database = DB::connection()
        ->getDatabaseName();
    $barrier = storage_path('framework/testing/' . Str::uuid());
    $workers = [];
    foreach (['tr_first', 'tr_second'] as $paymentId) {
        $purchase = Purchase::create([
            'buyer_user_id' => $buyer->id,
            'person_id' => $buyer->person_id,
            'plan_id' => $plan->id,
            'checkout_token' => (string) Str::uuid(),
            'plan_name' => $plan->name,
            'kind' => $plan->kind,
            'price' => $plan->price,
            'currency' => 'EUR',
            'duration_days' => 30,
        ]);
        $purchase->payments()
            ->create(['provider_resource_id' => $paymentId]);
        $workers[] = fixedPaymentWorker($database, $barrier, $paymentId);
    }

    File::ensureDirectoryExists($barrier);

    try {
        $connections = Concurrency::driver('process')
            ->run($workers, 25);
    } finally {
        File::deleteDirectory($barrier);
    }

    expect($connections[0])->not->toBe($connections[1]);
    $periods = AccessGrant::query()
        ->where('person_id', $buyer->person_id)
        ->orderBy('starts_at')
        ->get()
        ->map(static function (AccessGrant $grant): array {
            return [$grant->starts_at->toDateTimeString(), $grant->ends_at?->toDateTimeString()];
        })
        ->all();
    expect($periods)->toBe([
        ['2026-01-01 12:00:00', '2026-01-30 23:00:00'],
        ['2026-01-30 23:00:00', '2026-03-01 23:00:00'],
    ]);
})->skip(!$sharedDatabase, 'Requires a shared MySQL or MariaDB test database.');

function fixedPaymentWorker(string $database, string $barrier, string $paymentId): Closure
{
    return static function () use ($database, $barrier, $paymentId): int {
        if (!app()->environment('testing') || DB::connection()->getDatabaseName() !== $database) {
            throw new RuntimeException('Unexpected worker database.');
        }

        Carbon::setTestNow('2026-01-01 12:00:00');
        config(['mollie.key' => 'test_1234567890']);
        app()->instance(MollieApiClient::class, MollieApiClient::fake([
            GetPaymentRequest::class => MockResponse::ok([
                'resource' => 'payment',
                'id' => $paymentId,
                'status' => 'paid',
                'paidAt' => now()->toIso8601String(),
                'amount' => ['currency' => 'EUR', 'value' => '30.00'],
            ]),
        ]));
        $connectionId = (int) DB::scalar('SELECT CONNECTION_ID()');

        if ($paymentId === 'tr_first') {
            // Hold the first period uncommitted until the second worker blocks or calculates a competing period.
            AccessGrant::creating(static function () use ($barrier): void {
                touch($barrier . '/ready');
                retry(500, static function () use ($barrier): void {
                    if (is_file($barrier . '/competing')) {
                        return;
                    }

                    $waiting = is_file($barrier . '/second') && DB::table('information_schema.PROCESSLIST')
                        ->where('ID', (int) file_get_contents($barrier . '/second'))
                        ->where('INFO', 'like', '%from `people`%for update%')
                        ->exists();
                    if (!$waiting) {
                        throw new RuntimeException('Second confirmation did not reach the member lock.');
                    }
                }, 20);
            });
        } else {
            file_put_contents($barrier . '/second', (string) $connectionId);
            retry(500, static function () use ($barrier): void {
                if (!is_file($barrier . '/ready')) {
                    throw new RuntimeException('First confirmation did not reach grant creation.');
                }
            }, 20);
            AccessGrant::creating(static function () use ($barrier): void {
                touch($barrier . '/competing');
            });
        }

        app(MollieCheckoutService::class)
            ->sync($paymentId);

        return $connectionId;
    };
}
