<?php

use App\Models\Memberships\Checkout;
use App\Models\Memberships\Purchase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class)->in('Browser');

function createOriginalCheckout(Purchase $purchase): Checkout
{
    $checkout = Checkout::create([
        'buyer_user_id' => $purchase->buyer_user_id,
        'plan_id' => $purchase->plan_id,
        'checkout_token' => (string) Str::uuid(),
        'submission_signature' => Checkout::submissionSignature($purchase->plan->termsSignature(), []),
    ]);
    $purchase->update(['checkout_id' => $checkout->id, 'checkout_position' => 0]);

    return $checkout;
}
