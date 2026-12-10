<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\User;
use App\Models\UserInvitation;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class UserRoleTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    private function addSession(User $user): void
    {
        DB::table('sessions')->insert([
            'id' => 'session-'.$user->id,
            'user_id' => $user->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => '',
            'last_activity' => now()->getTimestamp(),
        ]);
    }

    /**
     * @param  list<string>  $roles
     * @return array<string, mixed>
     */
    private function payload(array $roles, string $reason = 'Изменение ролей', bool $confirm = false): array
    {
        return [
            'roles' => $roles,
            'reason' => $reason,
            'confirm' => $confirm,
        ];
    }

    public function test_admin_changes_a_role_with_reason(): void
    {
        $student = $this->userWithRole('student');
        $this->addSession($student);
        $student->createToken('test');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$student->id}/roles", $this->payload(
                ['teacher'],
                'Переведён на должность преподавателя',
            ))
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'teacher');

        $student->refresh();

        $this->assertSame(['teacher'], $student->getRoleNames()->all());

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.role_changed',
            'entity_id' => $student->id,
        ]);

        $this->assertDatabaseMissing('sessions', ['user_id' => $student->id]);
        $this->assertSame(0, $student->tokens()->count());
    }

    public function test_reason_is_required(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$student->id}/roles", ['roles' => ['teacher']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');
    }

    public function test_reason_must_be_meaningful(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$student->id}/roles", $this->payload(['teacher'], 'ок'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');
    }

    public function test_unknown_role_is_rejected(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$student->id}/roles", $this->payload(
                ['superuser'],
                'Проверка неизвестной роли',
            ))
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles.0');
    }

    public function test_staff_can_have_a_position_and_teacher(): void
    {
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$teacher->id}/roles", $this->payload(
                ['teacher', 'department_head'],
                'Совмещение должностей',
            ))
            ->assertOk();

        $teacher->refresh();
        $roles = $teacher->getRoleNames()->sort()->values()->all();

        $this->assertSame(['department_head', 'teacher'], $roles);
    }

    public function test_two_staff_positions_are_rejected(): void
    {
        $head = $this->userWithRole('department_head');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$head->id}/roles", $this->payload(
                ['dean', 'department_head'],
                'Проверка двух должностей',
            ))
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_position_conflict');
    }

    public function test_external_can_combine_with_teacher(): void
    {
        $external = $this->userWithRole('external_reviewer');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$external->id}/roles", $this->payload(
                ['teacher', 'external_reviewer'],
                'Внешний оценивающий и преподаватель',
            ))
            ->assertOk();

        $roles = $external->refresh()->getRoleNames()->sort()->values()->all();
        $this->assertSame(['external_reviewer', 'teacher'], $roles);
    }

    public function test_external_can_combine_with_a_staff_position(): void
    {
        $external = $this->userWithRole('external_reviewer');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$external->id}/roles", $this->payload(
                ['dean', 'external_reviewer'],
                'Декан и внешний оценивающий',
            ))
            ->assertOk();

        $roles = $external->refresh()->getRoleNames()->sort()->values()->all();
        $this->assertSame(['dean', 'external_reviewer'], $roles);
    }

    public function test_external_cannot_combine_with_student_or_admin(): void
    {
        $external = $this->userWithRole('external_reviewer');

        foreach (['student', 'admin'] as $role) {
            $this->actingAs($this->userWithRole('admin'))
                ->putJson("/api/v1/users/{$external->id}/roles", $this->payload(
                    ['external_reviewer', $role],
                    'Проверка изоляции',
                ))
                ->assertStatus(422)
                ->assertJsonPath('code', 'role_family_mixed');
        }
    }

    public function test_student_cannot_have_two_roles(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$student->id}/roles", $this->payload(
                ['student', 'teacher'],
                'Попытка смешать семейства',
            ))
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_family_mixed');
    }

    public function test_student_and_external_cannot_be_mixed(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$student->id}/roles", $this->payload(
                ['student', 'external_reviewer'],
                'Попытка смешать семейства',
            ))
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_family_mixed');
    }

    public function test_admin_cannot_be_combined_with_staff_roles(): void
    {
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$teacher->id}/roles", $this->payload(
                ['admin', 'teacher'],
                'Попытка смешать администратора с сотрудником',
            ))
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_family_mixed');
    }

    public function test_admin_can_be_assigned_as_a_single_role_family(): void
    {
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$teacher->id}/roles", $this->payload(
                ['admin'],
                'Назначение администратором',
            ))
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'admin');
    }

    public function test_duplicate_roles_are_rejected(): void
    {
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$teacher->id}/roles", $this->payload(
                ['student', 'student'],
                'Повтор роли',
            ))
            ->assertStatus(422)
            ->assertJsonValidationErrors('roles.1');
    }

    public function test_staff_must_keep_at_least_one_role(): void
    {
        $teacher = $this->userWithRole('teacher');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$teacher->id}/roles", $this->payload(
                [],
                'Попытка оставить без ролей',
            ))
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_last_required');
    }

    public function test_same_role_set_is_a_successful_noop(): void
    {
        $student = $this->userWithRole('student');
        $this->addSession($student);

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$student->id}/roles", $this->payload(
                ['student'],
                'Роль не меняется',
            ))
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'student');

        $student->refresh();
        $this->assertSame(['student'], $student->getRoleNames()->all());
        $this->assertDatabaseHas('sessions', ['user_id' => $student->id]);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.role_changed',
            'entity_id' => $student->id,
        ]);
    }

    public function test_admin_cannot_change_own_role(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->putJson("/api/v1/users/{$admin->id}/roles", $this->payload(
                ['student'],
                'Понижение самого себя',
            ))
            ->assertForbidden();
    }

    public function test_non_admin_cannot_change_roles(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('dean'))
            ->putJson("/api/v1/users/{$student->id}/roles", $this->payload(
                ['teacher'],
                'Попытка без прав',
            ))
            ->assertForbidden();
    }

    public function test_admin_blocks_and_unblocks_a_user(): void
    {
        $student = $this->userWithRole('student');
        $this->addSession($student);
        $admin = $this->userWithRole('admin');

        $invitation = UserInvitation::query()->create([
            'user_id' => $student->id,
            'token_hash' => hash('sha256', '123456'),
            'expires_at' => now()->addDay(),
        ]);

        $this->actingAs($admin)
            ->postJson("/api/v1/users/{$student->id}/block")
            ->assertOk()
            ->assertJsonPath('data.status', 'blocked');

        $this->assertDatabaseMissing('sessions', ['user_id' => $student->id]);
        $this->assertDatabaseMissing('user_invitations', ['id' => $invitation->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'user.blocked',
            'entity_id' => $student->id,
        ]);

        $this->actingAs($admin)
            ->postJson("/api/v1/users/{$student->id}/unblock")
            ->assertOk()
            ->assertJsonPath('data.status', 'active');
    }

    public function test_unblock_returns_pending_for_never_activated_user(): void
    {
        $pending = User::factory()->pending()->create();
        $pending->assignRole('student');
        $pending->forceFill(['status' => 'blocked'])->save();

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$pending->id}/unblock")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_already_blocked_user_is_rejected(): void
    {
        $blocked = User::factory()->blocked()->create();
        $blocked->assignRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$blocked->id}/block")
            ->assertStatus(409)
            ->assertJsonPath('code', 'already_blocked');
    }

    public function test_admin_cannot_block_self(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson("/api/v1/users/{$admin->id}/block")
            ->assertForbidden();
    }

    private function studentWithGroup(): User
    {
        $student = $this->userWithRole('student');
        $student->forceFill(['group_id' => Group::factory()->create()->id])->save();

        return $student;
    }

    public function test_active_practices_block_role_change_without_confirm(): void
    {
        $student = $this->studentWithGroup();
        $groupId = $student->group_id;
        $this->reportDiary($student, $this->userWithRole('teacher'));

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$student->id}/roles", $this->payload(
                ['external_reviewer'],
                'Перевод на должность внешнего оценивающего',
            ))
            ->assertStatus(409)
            ->assertJsonPath('code', 'active_practices')
            ->assertJsonPath('active_assignments', 1);

        $student->refresh();
        $this->assertSame(['student'], $student->getRoleNames()->all());
        $this->assertSame($groupId, $student->group_id);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'user.role_changed',
            'entity_id' => $student->id,
        ]);
    }

    public function test_confirmed_role_change_clears_group_and_writes_audit(): void
    {
        $student = $this->studentWithGroup();
        $this->reportDiary($student, $this->userWithRole('teacher'));

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$student->id}/roles", $this->payload(
                ['external_reviewer'],
                'Перевод на должность внешнего оценивающего',
                true,
            ))
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'external_reviewer');

        $student->refresh();
        $this->assertSame(['external_reviewer'], $student->getRoleNames()->all());
        $this->assertNull($student->group_id);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'user.role_changed')
            ->where('entity_id', $student->id)
            ->firstOrFail();
        $this->assertSame(1, $audit->after['active_assignments']);
        $this->assertTrue($audit->after['confirmed']);
        $this->assertSame(['external_reviewer'], $audit->after['roles']);
        $this->assertSame(['student'], $audit->before['roles']);
    }

    public function test_published_diary_does_not_require_confirm(): void
    {
        $student = $this->studentWithGroup();
        $diary = $this->reportDiary($student, $this->userWithRole('teacher'));
        $diary->update(['final_grade' => 75]);

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$student->id}/roles", $this->payload(
                ['external_reviewer'],
                'Практика завершена, перевод на должность',
            ))
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'external_reviewer');
    }

    public function test_teacher_to_student_does_not_require_confirm(): void
    {
        $teacher = $this->userWithRole('teacher');
        $teacher->forceFill(['group_id' => Group::factory()->create()->id])->save();
        $groupId = $teacher->group_id;

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$teacher->id}/roles", $this->payload(
                ['student'],
                'Возврат к обучению',
            ))
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'student');

        $teacher->refresh();
        $this->assertSame(['student'], $teacher->getRoleNames()->all());
        $this->assertSame($groupId, $teacher->group_id);
    }

    public function test_confirm_must_be_boolean(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->putJson("/api/v1/users/{$student->id}/roles", [
                'roles' => ['teacher'],
                'reason' => 'Проверка некорректного подтверждения',
                'confirm' => 'yes',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirm');
    }
}
