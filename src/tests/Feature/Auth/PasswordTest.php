<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_user_can_change_password(): void
    {
        $user = User::factory()->mustChangePassword()->create([
            'password' => bcrypt('temporary-password'),
        ]);

        $this->actingAs($user)
            ->postJson('/api/v1/auth/password', [
                'current_password' => 'temporary-password',
                'password' => 'permanent-password',
                'password_confirmation' => 'permanent-password',
            ])
            ->assertOk();

        $user->refresh();

        $this->assertFalse((bool) $user->must_change_password);
        $this->assertNotNull($user->password_set_at);
        $this->assertTrue(Hash::check('permanent-password', (string) $user->password));
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('temporary-password')]);

        $this->actingAs($user)
            ->postJson('/api/v1/auth/password', [
                'current_password' => 'wrong-password',
                'password' => 'permanent-password',
                'password_confirmation' => 'permanent-password',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_current_password');

        $this->assertTrue(Hash::check('temporary-password', (string) $user->fresh()->password));
    }

    public function test_password_confirmation_is_required(): void
    {
        $user = User::factory()->create(['password' => bcrypt('temporary-password')]);

        $this->actingAs($user)
            ->postJson('/api/v1/auth/password', [
                'current_password' => 'temporary-password',
                'password' => 'permanent-password',
                'password_confirmation' => 'mismatch',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_guest_cannot_change_password(): void
    {
        $this->postJson('/api/v1/auth/password', [
            'current_password' => 'temporary-password',
            'password' => 'permanent-password',
            'password_confirmation' => 'permanent-password',
        ])
            ->assertStatus(401);
    }
}
