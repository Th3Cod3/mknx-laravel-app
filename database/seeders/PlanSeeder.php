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
                'name' => 'Stamp card',
                'description' => 'One prepaid visit, usable within 180 days of activation.',
                'kind' => PlanKind::StampCard,
                'audience' => Audience::Adult,
                'price' => '12.00',
                'duration_days' => 180,
                'visits' => 1,
                'active' => true,
            ],
            [
                'name' => '10-visit stamp card',
                'description' => 'Ten prepaid visits, usable within 365 days of activation.',
                'kind' => PlanKind::StampCard,
                'audience' => Audience::Adult,
                'price' => '100.00',
                'duration_days' => 365,
                'visits' => 10,
                'active' => true,
            ],
            [
                'name' => 'Monthly subscription',
                'description' => 'Monthly membership for adults.',
                'kind' => PlanKind::Recurring,
                'audience' => Audience::Adult,
                'price' => '40.00',
                'billing_interval' => '1 month',
                'active' => true,
            ],
            [
                'name' => 'Monthly subscription',
                'description' => 'Monthly membership for a child, paid for by their guardian.',
                'kind' => PlanKind::Recurring,
                'audience' => Audience::Child,
                'price' => '25.00',
                'billing_interval' => '1 month',
                'active' => true,
            ],
        ];

        foreach ($plans as $plan) {
            Plan::query()->firstOrCreate([
                'name' => $plan['name'],
                'audience' => $plan['audience'],
            ], [
                'currency' => Currency::EUR,
                'terms' => null,
                'billing_interval' => null,
                'duration_days' => null,
                'visits' => null,
                'weekly_limit' => null,
                ...$plan,
            ]);
        }
    }
}
