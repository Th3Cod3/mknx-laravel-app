<?php

use App\Http\Controllers\Memberships\CheckoutController;
use App\Http\Requests\Memberships\CheckoutRequest;
use App\Models\Members\Person;
use App\Models\Memberships\Checkout;
use App\Models\Memberships\Plan;
use App\Models\Memberships\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mollie\Api\MollieApiClient;
use Tests\TestCase;

$sharedDatabase = in_array(getenv('DB_CONNECTION'), ['mysql', 'mariadb'], true);
uses(TestCase::class);
if ($sharedDatabase) {
    uses(DatabaseTruncation::class);
}

it('serializes competing recurring checkouts for the same children across processes', function () {
    $buyer = User::factory()
        ->create();
    $children = Person::factory()
        ->count(2)
        ->create(['type' => 'child']);
    $buyer->person->children()
        ->attach($children);
    $plan = Plan::create([
        'name' => 'Monthly',
        'kind' => 'recurring',
        'audience' => 'child',
        'active' => true,
        'price' => '40.00',
        'currency' => 'EUR',
        'billing_interval' => '1 month',
    ]);
    $buyerId = $buyer->id;
    $planId = $plan->id;
    $childIds = $children->modelKeys();
    $database = DB::connection()
        ->getDatabaseName();

    $submit = concurrentSubmission($database, $buyerId, $planId, $childIds);
    [$first, $second] = Concurrency::driver('process')
        ->run([$submit, $submit]);

    expect([count($first), count($second)])->toEqualCanonicalizing([0, 2]);
    expect(Purchase::pluck('person_id')->all())->toEqualCanonicalizing($childIds);
    expect(Purchase::count())->toBe(2);
})->skip(!$sharedDatabase, 'Requires a shared MySQL or MariaDB test database.');

/**
 * @param list<string> $childIds
 */
function concurrentSubmission(string $database, string $buyerId, string $planId, array $childIds): Closure
{
    return static function () use ($database, $buyerId, $planId, $childIds): array {
        abort_unless(
            app()->environment('testing') && DB::connection()
                ->getDatabaseName() === $database,
            403,
        );
        app()->instance(MollieApiClient::class, MollieApiClient::fake());
        auth()->loginUsingId($buyerId);
        $token = (string) Str::uuid();
        $request = CheckoutRequest::create('/checkout', 'POST', [
            'checkout_token' => $token,
            'terms_signature' => Plan::findOrFail($planId)
                ->termsSignature(),
            'plan_id' => $planId,
            'accepted_terms' => true,
            'children' => [['id' => $childIds[0]], ['id' => $childIds[1]]],
        ]);
        $request->setContainer(app())
            ->setLaravelSession(session()->driver());
        $request->validateResolved();
        app()->call([app(CheckoutController::class), 'store'], ['request' => $request]);

        return Checkout::where('checkout_token', $token)
            ->sole()->purchases->modelKeys();
    };
}
