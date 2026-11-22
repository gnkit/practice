<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Models\Department;
use App\Models\Faculty;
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
                'phone' => '+77011234567',
            ])
            ->assertOk()
            ->assertJsonPath('data.last_name', 'Петров');

        $student->refresh();

        $this->assertSame('Петров Пётр Сергеевич', $student->name);
        $this->assertSame('+77011234567', $student->phone);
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
                'phone' => '+77010000000',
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

    public function test_umo_cannot_update_profiles(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('umo'))
            ->patchJson("/api/v1/users/{$student->id}", ['last_name' => 'Новый'])
            ->assertForbidden();
    }

    public function test_user_updates_own_phone_and_email(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($student)
            ->patchJson('/api/v1/auth/me', [
                'phone' => '+77015550000',
                'email' => 'student@example.com',
            ])
            ->assertOk()
            ->assertJsonPath('data.phone', '+77015550000')
            ->assertJsonPath('data.email', 'student@example.com');
    }

    public function test_self_service_cannot_change_role_or_status(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($student)
            ->patchJson('/api/v1/auth/me', [
                'phone' => '+77015550000',
                'roles' => ['admin'],
                'status' => 'blocked',
            ])
            ->assertOk();

        $student->refresh();

        $this->assertTrue($student->hasRole('student'));
        $this->assertSame('active', $student->status);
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
        $this->patchJson('/api/v1/auth/me', ['phone' => '+77015550000'])->assertUnauthorized();
    }

    public function test_admin_replaces_scopes_of_a_dean(): void
    {
        $first = Faculty::factory()->create();
        $second = Faculty::factory()->create();
        $department = Department::factory()->create();

        $dean = $this->userWithRole('dean');
        $dean->scopes()->create(['scope_type' => 'faculty', 'scope_id' => $first->id]);

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$dean->id}/scopes", [
                'scopes' => [
                    ['scope_type' => 'faculty', 'scope_id' => $second->id],
                    ['scope_type' => 'department', 'scope_id' => $department->id],
                ],
            ])
            ->assertOk();

        $scopes = $dean->scopes()->get()
            ->map(static fn ($scope): string => $scope->scope_type.':'.$scope->scope_id)
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['department:'.$department->id, 'faculty:'.$second->id], $scopes);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.scopes_updated']);
    }

    public function test_scopes_are_deduplicated(): void
    {
        $faculty = Faculty::factory()->create();
        $dean = $this->userWithRole('dean');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$dean->id}/scopes", [
                'scopes' => [
                    ['scope_type' => 'faculty', 'scope_id' => $faculty->id],
                    ['scope_type' => 'faculty', 'scope_id' => $faculty->id],
                ],
            ])
            ->assertOk();

        $this->assertSame(1, $dean->scopes()->count());
    }

    public function test_scopes_are_only_for_dean_and_head(): void
    {
        $teacher = $this->userWithRole('teacher');
        $faculty = Faculty::factory()->create();

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$teacher->id}/scopes", [
                'scopes' => [['scope_type' => 'faculty', 'scope_id' => $faculty->id]],
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'scopes_not_applicable');
    }

    public function test_unknown_scope_is_rejected(): void
    {
        $dean = $this->userWithRole('dean');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$dean->id}/scopes", [
                'scopes' => [['scope_type' => 'faculty', 'scope_id' => 999999]],
            ])
            ->assertStatus(422);
    }

    public function test_umo_cannot_edit_scopes(): void
    {
        $dean = $this->userWithRole('dean');

        $this->actingAs($this->userWithRole('umo'))
            ->putJson("/api/v1/users/{$dean->id}/scopes", ['scopes' => []])
            ->assertForbidden();
    }
}
