<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Enums\UserStatus;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class UserProfileTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_admin_updates_profile_and_display_name(): void
    {
        $student = $this->userWithRole('student');
        $student->forceFill(['last_name' => 'Старый', 'first_name' => 'Иван'])->save();

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/users/{$student->id}", [
                'last_name' => 'Петров',
                'first_name' => 'Пётр',
                'middle_name' => 'Сергеевич',
            ])
            ->assertOk()
            ->assertJsonPath('data.last_name', 'Петров');

        $student->refresh();

        $this->assertSame('Петров Пётр Сергеевич', $student->name);
    }

    public function test_email_must_be_unique(): void
    {
        $first = $this->userWithRole('student');
        $first->forceFill(['email' => 'first@example.com'])->save();
        $second = $this->userWithRole('teacher');

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/users/{$second->id}", ['email' => 'first@example.com'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_user_can_keep_own_email(): void
    {
        $student = $this->userWithRole('student');
        $student->forceFill(['email' => 'own@example.com'])->save();

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/users/{$student->id}", [
                'email' => 'own@example.com',
            ])
            ->assertOk();
    }

    public function test_profile_update_is_audited(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/users/{$student->id}", ['last_name' => 'Новый'])
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.profile_updated',
            'entity_id' => $student->id,
        ]);
    }

    public function test_system_fields_cannot_be_mass_assigned(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->patchJson("/api/v1/users/{$student->id}", [
                'last_name' => 'Новый',
                'status' => 'blocked',
                'must_change_password' => true,
                'auth_provider' => 'sso',
                'external_id' => 'foreign-id',
            ])
            ->assertOk();

        $student->refresh();

        $this->assertSame(UserStatus::Active, $student->status);
        $this->assertFalse((bool) $student->must_change_password);
        $this->assertSame('local', $student->auth_provider);
        $this->assertNull($student->external_id);
    }

    public function test_non_admin_cannot_update_profiles(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('dean'))
            ->patchJson("/api/v1/users/{$student->id}", ['last_name' => 'Новый'])
            ->assertForbidden();
    }

    public function test_user_updates_own_email(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($student)
            ->patchJson('/api/v1/auth/me', [
                'email' => 'student@example.com',
            ])
            ->assertOk()
            ->assertJsonPath('data.email', 'student@example.com')
            ->assertJsonPath('data.course', null);
    }

    public function test_self_service_cannot_change_course(): void
    {
        $student = $this->userWithRole('student', ['course' => 1]);

        $this->actingAs($student)
            ->patchJson('/api/v1/auth/me', ['course' => 5])
            ->assertOk()
            ->assertJsonPath('data.course', 1);

        $this->assertSame(1, $student->refresh()->course);
    }

    public function test_self_service_cannot_change_role_or_status(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($student)
            ->patchJson('/api/v1/auth/me', [
                'roles' => ['admin'],
                'status' => 'blocked',
            ])
            ->assertOk();

        $student->refresh();

        $this->assertTrue($student->hasRole('student'));
        $this->assertSame(UserStatus::Active, $student->status);
    }

    public function test_self_service_email_must_be_unique(): void
    {
        $taken = $this->userWithRole('teacher');
        $taken->forceFill(['email' => 'taken@example.com'])->save();
        $student = $this->userWithRole('student');

        $this->actingAs($student)
            ->patchJson('/api/v1/auth/me', ['email' => 'taken@example.com'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_guest_cannot_update_own_profile(): void
    {
        $this->patchJson('/api/v1/auth/me', ['email' => 'new@example.com'])->assertUnauthorized();
    }

    public function test_scopes_endpoint_is_gone(): void
    {
        $dean = $this->userWithRole('dean');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$dean->id}/scopes", ['scopes' => []])
            ->assertNotFound();
    }
}
