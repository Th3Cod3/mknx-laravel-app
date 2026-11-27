<?php

namespace Tests\Feature\Gym;

use App\Models\Memberships\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CheckoutAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_published_plans_appear_in_the_catalog(): void
    {
        $public = $this->plan('Available', true);
        $this->plan('Draft', false);

        $this->get(route('membership'))->assertInertia(fn (Assert $page) => $page->component('memberships/Membership'));
        $this->get(route('membership', ['category' => 'stamp_card']))->assertInertia(
            fn (Assert $page) => $page->component('memberships/MembershipOptions')
                ->where('category', 'stamp_card')
                ->has('plans.data', 1)
                ->where('plans.data.0.id', $public->id)
                ->where('plans.data.0.kind', ['value' => 'stamp_card', 'name' => 'Stamp card'])
                ->missing('plans.data.0.created_at'),
        );
    }

    public function test_membership_categories_keep_child_plans_separate_from_adult_stamp_cards_and_subscriptions(): void
    {
        $stampCard = $this->plan('Single stamp card', true);
        $sharedPass = $this->plan('Open visit', true);
        $sharedPass->update(['audience' => 'all', 'price' => '25.00']);
        $subscription = $this->plan('Monthly membership', true);
        $subscription->update(['kind' => 'recurring', 'visits' => null, 'billing_interval' => '1 month']);
        $fixed = $this->plan('Fixed membership', true);
        $fixed->update(['kind' => 'fixed', 'visits' => null, 'price' => '30.00']);
        $kids = $this->plan('Kids stamp card', true);
        $kids->update(['audience' => 'child']);

        $this->get(route('membership', ['category' => 'stamp_card']))->assertInertia(
            fn (Assert $page) => $page->component('memberships/MembershipOptions')
                ->has('plans.data', 2)
                ->where('plans.data.0.id', $stampCard->id)
                ->where('plans.data.1.id', $sharedPass->id),
        );
        $this->get(route('membership', ['category' => 'subscription']))->assertInertia(
            fn (Assert $page) => $page->component('memberships/MembershipOptions')
                ->has('plans.data', 2)
                ->where('plans.data.0.id', $subscription->id)
                ->where('plans.data.1.id', $fixed->id),
        );
        $this->get(route('membership', ['category' => 'kids']))->assertInertia(
            fn (Assert $page) => $page->component('memberships/MembershipOptions')
                ->has('plans.data', 1)->where('plans.data.0.id', $kids->id),
        );
        $this->get(route('membership', ['category' => 'unknown']))->assertNotFound();
    }

    private function plan(string $name, bool $active): Plan
    {
        return Plan::create([
            'name' => $name,
            'terms' => 'One-time purchase',
            'kind' => 'stamp_card',
            'audience' => 'adult',
            'price' => '20.00',
            'currency' => 'EUR',
            'duration_days' => 60,
            'visits' => 1,
            'active' => $active,
        ]);
    }
}
