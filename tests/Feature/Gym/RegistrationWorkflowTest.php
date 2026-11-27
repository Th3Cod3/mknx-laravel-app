<?php

namespace Tests\Feature\Gym;

use App\Models\Auth\Permission;
use App\Models\Memberships\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_changes_are_restricted_and_logged(): void
    {
        $member = User::factory()->create();
        $admin = User::factory()->create();
        Permission::findOrCreate('plan.create');
        Permission::findOrCreate('plan.update');
        $admin->givePermissionTo(['plan.create', 'plan.update']);

        $input = [
            'name' => 'Kids', 'kind' => 'recurring', 'audience' => 'child',
            'price' => '25.00', 'billing_interval' => '1 month', 'active' => true,
            'terms' => 'Monthly billing; cancellation by contacting staff.',
        ];
        $this->actingAs($member)->post(route('plans.store'), $input)->assertForbidden();
        $this->actingAs($admin)->post(route('plans.store'), $input)->assertRedirect();
        $plan = Plan::query()->firstOrFail();
        $this->actingAs($member)->put(route('plans.update', $plan), $input)->assertForbidden();
        $this->actingAs($admin)->put(route('plans.update', $plan), [...$input, 'price' => '26.00'])
            ->assertRedirect();
        $this->assertSame('26.00', $plan->fresh()->price);
        $this->assertDatabaseHas('activity_log', ['subject_type' => Plan::class, 'subject_id' => $plan->id]);
    }
}
