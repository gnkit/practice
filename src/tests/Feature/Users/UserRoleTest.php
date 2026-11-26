<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\User;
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

    public function test_admin_changes_a_role_with_reason(): void
    {
        $student = $this->userWithRole('student');
        $this->addSession($student);
        $student->createToken('test');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/role", [
                'role' => 'teacher',
                'reason' => 'Переведён на должность преподавателя',
            ])
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'teacher');

        $student->refresh();

        $this->assertSame('teacher', $student->getRoleNames()->first());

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
            ->postJson("/api/v1/users/{$student->id}/role", ['role' => 'teacher'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');
    }

    public function test_reason_must_be_meaningful(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/role", [
                'role' => 'teacher',
                'reason' => 'ок',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');
    }

    public function test_unknown_role_is_rejected(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/role", [
                'role' => 'superuser',
                'reason' => 'Проверка неизвестной роли',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('role');
    }

    public function test_same_role_is_rejected(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/role", [
                'role' => 'student',
                'reason' => 'Роль не меняется',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'role_unchanged');
    }

    public function test_admin_cannot_change_own_role(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson("/api/v1/users/{$admin->id}/role", [
                'role' => 'student',
                'reason' => 'Понижение самого себя',
            ])
            ->assertForbidden();
    }

    public function test_umo_cannot_change_roles(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('umo'))
            ->postJson("/api/v1/users/{$student->id}/role", [
                'role' => 'teacher',
                'reason' => 'Попытка без прав',
            ])
            ->assertForbidden();
    }

    public function test_admin_blocks_and_unblocks_a_user(): void
    {
        $student = $this->userWithRole('student');
        $this->addSession($student);
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->postJson("/api/v1/users/{$student->id}/block")
            ->assertOk()
            ->assertJsonPath('data.status', 'blocked');

        $this->assertDatabaseMissing('sessions', ['user_id' => $student->id]);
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
            ->postJson("/api/v1/users/{$student->id}/role", [
                'role' => 'subject_teacher',
                'reason' => 'Перевод на должность предметника',
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'active_practices')
            ->assertJsonPath('active_assignments', 1);

        $student->refresh();
        $this->assertSame('student', $student->getRoleNames()->first());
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
            ->postJson("/api/v1/users/{$student->id}/role", [
                'role' => 'subject_teacher',
                'reason' => 'Перевод на должность предметника',
                'confirm' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'subject_teacher');

        $student->refresh();
        $this->assertSame('subject_teacher', $student->getRoleNames()->first());
        $this->assertNull($student->group_id);

        /** @var AuditLog $audit */
        $audit = AuditLog::query()
            ->where('action', 'user.role_changed')
            ->where('entity_id', $student->id)
            ->firstOrFail();
        $this->assertSame(1, $audit->after['active_assignments']);
        $this->assertTrue($audit->after['confirmed']);
    }

    public function test_published_diary_does_not_require_confirm(): void
    {
        $student = $this->studentWithGroup();
        $diary = $this->reportDiary($student, $this->userWithRole('teacher'));
        $diary->update(['final_grade' => 75]);

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/role", [
                'role' => 'subject_teacher',
                'reason' => 'Практика завершена, перевод на должность',
            ])
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'subject_teacher');
    }

    public function test_teacher_to_student_does_not_require_confirm(): void
    {
        $teacher = $this->userWithRole('teacher');
        $teacher->forceFill(['group_id' => Group::factory()->create()->id])->save();
        $groupId = $teacher->group_id;

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$teacher->id}/role", [
                'role' => 'student',
                'reason' => 'Возврат к обучению',
            ])
            ->assertOk()
            ->assertJsonPath('data.roles.0', 'student');

        $teacher->refresh();
        $this->assertSame('student', $teacher->getRoleNames()->first());
        $this->assertSame($groupId, $teacher->group_id);
    }

    public function test_confirm_must_be_boolean(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/role", [
                'role' => 'teacher',
                'reason' => 'Проверка некорректного подтверждения',
                'confirm' => 'yes',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('confirm');
    }
}
