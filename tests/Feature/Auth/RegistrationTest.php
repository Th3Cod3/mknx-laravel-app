<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    public function test_registration_screen_can_be_rendered()
    {
        $response = $this->get(route('register'));

        $response->assertOk();
    }

    public function test_new_users_can_register()
    {
        $response = $this->post(route('register.store'), [
            'first_name' => 'Test', 'last_name' => 'User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $this->assertDatabaseHas('people', [
            'id' => auth()->user()->person_id,
            'first_name' => 'Test',
            'last_name' => 'User',
        ]);
        $response->assertRedirect(route('dashboard', absolute: false));
    }

    public function test_registration_requires_both_names_and_rejects_null_or_blank_values(): void
    {
        foreach (['first_name', 'last_name'] as $field) {
            foreach (['missing', null, '', '   '] as $value) {
                $input = [
                    'first_name' => 'Test', 'last_name' => 'User', 'email' => 'test@example.com',
                    'password' => 'password', 'password_confirmation' => 'password',
                ];
                if ($value === 'missing') {
                    unset($input[$field]);
                } else {
                    $input[$field] = $value;
                }

                $this->post(route('register.store'), $input)->assertSessionHasErrors($field);
                $this->assertGuest();
            }
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('people', 0);
    }
}
