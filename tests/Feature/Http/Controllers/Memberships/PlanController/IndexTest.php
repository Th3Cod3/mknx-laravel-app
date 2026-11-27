<?php

namespace Tests\Feature\Http\Controllers\Memberships\PlanController;

use App\Models\Auth\Permission;
use App\Models\Memberships\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_management_shares_only_form_fields_and_all_enum_options(): void
    {
        $staff = User::factory()->create();
        $staff->givePermissionTo(Permission::findOrCreate('plan.list'));
        $plan = Plan::create([
            'name' => 'Class card',
            'kind' => 'stamp_card',
            'audience' => 'adult',
            'price' => '12.00',
            'currency' => 'EUR',
            'duration_days' => 60,
            'visits' => 2,
            'active' => false,
        ]);

        $this->actingAs($staff)->get(route('plans.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('memberships/Plans')
                ->where('plans.data', [[
                    'id' => $plan->id,
                    'name' => 'Class card',
                    'description' => null,
                    'terms' => null,
                    'kind' => ['value' => 'stamp_card', 'name' => 'Stamp card'],
                    'audience' => ['value' => 'adult', 'name' => 'Adults'],
                    'price' => '12.00',
                    'currency' => ['value' => 'EUR', 'name' => 'EUR'],
                    'billing_interval' => null,
                    'duration_days' => 60,
                    'visits' => 2,
                    'weekly_limit' => null,
                    'active' => false,
                ]])
                ->where('kinds', [
                    ['value' => 'recurring', 'name' => 'Recurring subscription'],
                    ['value' => 'fixed', 'name' => 'Fixed-duration subscription'],
                    ['value' => 'stamp_card', 'name' => 'Stamp card'],
                ])
                ->where('audiences', [
                    ['value' => 'adult', 'name' => 'Adults'],
                    ['value' => 'child', 'name' => 'Children'],
                    ['value' => 'all', 'name' => 'Everyone'],
                ])
                ->where('currencies', [['value' => 'EUR', 'name' => 'EUR']]));
    }
}
