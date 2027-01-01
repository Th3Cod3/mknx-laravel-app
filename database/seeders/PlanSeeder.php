<?php

namespace Database\Seeders;

use App\Enums\Billing\Currency;
use App\Enums\Memberships\Audience;
use App\Enums\Memberships\PlanKind;
use App\Models\Memberships\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'description' => 'Monthly membership for adults.',
                'coverage' => 'This membership covers your own training.',
                'audience' => Audience::Adult,
                'price' => '40.00',
            ],
            [
                'description' => 'Monthly membership for a child, paid for by their guardian.',
                'coverage' => 'As guardian, you pay for each child you select. Each child has a separate membership.',
                'audience' => Audience::Child,
                'price' => '25.00',
            ],
        ];

        foreach ($plans as $plan) {
            Plan::query()->firstOrCreate([
                'kind' => PlanKind::Recurring,
                'audience' => $plan['audience'],
            ], [
                'name' => 'Monthly subscription',
                'description' => $plan['description'],
                'terms' => <<<MARKDOWN
                    **Who this covers**

                    {$plan['coverage']}

                    **Monthly payments**

                    By completing your first payment, you authorize MKNX to collect the monthly price shown at checkout
                    for each membership through Mollie. Each membership renews automatically every month until cancelled.

                    **Cancellation**

                    To request cancellation, contact MKNX and specify which membership you want to cancel.
                    Ask for confirmation of the final payment date and the last day of training access.
                    MARKDOWN,
                'price' => $plan['price'],
                'currency' => Currency::EUR,
                'billing_interval' => '1 month',
                'active' => false,
            ]);
        }
    }
}
