<?php

use App\Models\Billing\PaymentReference;
use App\Models\Members\AccessGrant;
use App\Models\Members\Person;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('active access requires a current grant with visits available', function (
    int $startOffset,
    ?int $endOffset,
    ?int $visits,
    bool $active,
): void {
    $now = Carbon::now()->startOfSecond();
    Carbon::setTestNow($now);
    $person = Person::factory()->create();
    $payment = PaymentReference::create([
        'provider_resource_id' => 'tr_grant',
        'status' => 'paid',
    ]);

    $grant = $person->accessGrants()->create([
        'payment_reference_id' => $payment->id,
        'kind' => $visits === null ? 'recurring' : 'stamp_card',
        'starts_at' => $now->copy()->addSeconds($startOffset),
        'ends_at' => $endOffset === null ? null : $now->copy()->addSeconds($endOffset),
        'remaining_visits' => $visits,
    ]);

    expect(AccessGrant::query()->active()->whereKey($grant)->exists())->toBe($active);
})->with([
    'future' => [1, null, 1, false],
    'start is inclusive' => [0, null, 1, true],
    'before expiry' => [-1, 1, 1, true],
    'end is exclusive' => [-1, 0, 1, false],
    'expired' => [-2, -1, 1, false],
    'exhausted' => [-1, null, 0, false],
    'unlimited visits' => [-1, 1, null, true],
    'unlimited visits after expiry' => [-2, -1, null, false],
]);
