<?php

namespace Tests\Feature\Http\Controllers\Auth\Passkey;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_integer_passkeys_with_uuid_users_are_bound_and_only_the_owner_can_delete_them(): void
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $passkey = $owner->passkeys()->create([
            'name' => 'Test key', 'credential_id' => 'credential-delete', 'credential' => [],
        ]);
        $this->assertIsInt($passkey->id);
        $this->assertSame($owner->id, $passkey->user_id);

        $this->actingAs($stranger)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('passkey.destroy', $passkey))->assertForbidden();
        $this->assertDatabaseHas('passkeys', ['id' => $passkey->id]);

        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->delete(route('passkey.destroy', $passkey))->assertRedirect();
        $this->assertDatabaseMissing('passkeys', ['id' => $passkey->id]);
    }
}
