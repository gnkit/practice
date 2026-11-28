<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Role;
use App\Models\User;
use App\Support\DataScope;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DataScopeTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_user_scopes_table_is_gone(): void
    {
        $this->assertFalse(Schema::hasTable('user_scopes'));
    }

    public function test_admin_with_placement_is_global(): void
    {
        [$faculty] = $this->academicUnit('Факультет А');

        $admin = $this->userWithRole('admin', ['faculty_id' => $faculty->id]);

        $this->assertTrue(DataScope::isGlobal($admin));
        $this->assertFalse(DataScope::isScoped($admin));
    }

    public function test_umo_and_ccibp_are_global(): void
    {
        foreach (['umo', 'ccibp'] as $role) {
            $user = $this->userWithRole($role);

            $this->assertTrue(DataScope::isGlobal($user), $role.' should be global');
            $this->assertFalse(DataScope::isScoped($user), $role.' should not be scoped');
        }
    }

    public function test_dean_without_faculty_is_scoped_and_cannot_view_students(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $student = $this->reportStudent($faculty, $department, $group);

        $dean = $this->userWithRole('dean');

        $this->assertTrue(DataScope::isScoped($dean));
        $this->assertFalse(DataScope::isGlobal($dean));
        $this->assertFalse(DataScope::canViewStudent($dean, $student));
    }

    public function test_dean_with_faculty_scope_sees_only_own_students(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $diaryA = $this->reportDiary($studentA, $tutor);

        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');
        $diaryB = $this->reportDiary($studentB, $tutor);

        $dean = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);

        $this->assertFalse(DataScope::isGlobal($dean));
        $this->assertTrue(DataScope::isScoped($dean));

        $this->assertSame([$facultyA->id], DataScope::scopeIds($dean, 'faculty'));
        $this->assertSame([], DataScope::scopeIds($dean, 'department'));

        $this->assertTrue(DataScope::canViewStudent($dean, $studentA));
        $this->assertFalse(DataScope::canViewStudent($dean, $studentB));

        $this->assertTrue(DataScope::canViewAssignment($dean, $diaryA->assignment));
        $this->assertFalse(DataScope::canViewAssignment($dean, $diaryB->assignment));

        $this->assertTrue(DataScope::canViewDiary($dean, $diaryA));
        $this->assertFalse(DataScope::canViewDiary($dean, $diaryB));

        $this->assertTrue(DataScope::canViewOrder($dean, $diaryA->assignment->order));
        $this->assertFalse(DataScope::canViewOrder($dean, $diaryB->assignment->order));

        $students = User::query();
        DataScope::applyToStudents($students, $dean);

        $ids = $students->pluck('id')->all();

        $this->assertContains($studentA->id, $ids);
        $this->assertNotContains($studentB->id, $ids);
    }

    public function test_department_head_with_department_scope_sees_only_own_students(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $diaryA = $this->reportDiary($studentA, $tutor);

        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');
        $diaryB = $this->reportDiary($studentB, $tutor);

        $head = $this->userWithRole('department_head', [
            'department_id' => $departmentB->id,
            'faculty_id' => $facultyA->id,
        ]);

        $this->assertFalse(DataScope::isGlobal($head));
        $this->assertTrue(DataScope::isScoped($head));

        $this->assertSame([], DataScope::scopeIds($head, 'faculty'));
        $this->assertSame([$departmentB->id], DataScope::scopeIds($head, 'department'));

        $this->assertFalse(DataScope::canViewStudent($head, $studentA));
        $this->assertTrue(DataScope::canViewStudent($head, $studentB));

        $this->assertFalse(DataScope::canViewAssignment($head, $diaryA->assignment));
        $this->assertTrue(DataScope::canViewAssignment($head, $diaryB->assignment));

        $this->assertFalse(DataScope::canViewDiary($head, $diaryA));
        $this->assertTrue(DataScope::canViewDiary($head, $diaryB));

        $this->assertFalse(DataScope::canViewOrder($head, $diaryA->assignment->order));
        $this->assertTrue(DataScope::canViewOrder($head, $diaryB->assignment->order));
    }

    public function test_custom_role_with_users_view_is_scoped(): void
    {
        [$faculty] = $this->academicUnit('Факультет А');

        $role = Role::findOrCreate('faculty_supervisor', 'web');
        $role->syncPermissions(['users.view']);
        $supervisor = $this->userWithRole('faculty_supervisor', ['faculty_id' => $faculty->id]);

        $this->assertTrue(DataScope::isScoped($supervisor));
        $this->assertFalse(DataScope::isGlobal($supervisor));
        $this->assertSame([$faculty->id], DataScope::scopeIds($supervisor, 'faculty'));
    }

    public function test_custom_role_with_users_view_all_is_global(): void
    {
        [$faculty] = $this->academicUnit('Факультет А');

        $role = Role::findOrCreate('faculty_supervisor', 'web');
        $role->syncPermissions(['users.view', 'users.view_all']);
        $supervisor = $this->userWithRole('faculty_supervisor', ['faculty_id' => $faculty->id]);

        $this->assertTrue(DataScope::isGlobal($supervisor));
        $this->assertFalse(DataScope::isScoped($supervisor));
    }

    public function test_custom_role_without_users_view_is_global_even_with_placement(): void
    {
        [$faculty] = $this->academicUnit('Факультет А');

        $role = Role::findOrCreate('order_supervisor', 'web');
        $role->syncPermissions(['orders.view']);
        $supervisor = $this->userWithRole('order_supervisor', ['faculty_id' => $faculty->id]);

        $this->assertTrue(DataScope::isGlobal($supervisor));
        $this->assertFalse(DataScope::isScoped($supervisor));
    }

    public function test_custom_role_with_users_view_and_without_placement_sees_nothing(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($faculty, $department, $group);

        $role = Role::findOrCreate('faculty_supervisor', 'web');
        $role->syncPermissions(['users.view']);
        $supervisor = $this->userWithRole('faculty_supervisor');

        $this->assertTrue(DataScope::isScoped($supervisor));
        $this->assertSame([], DataScope::scopeIds($supervisor, 'faculty'));
        $this->assertSame([], DataScope::scopeIds($supervisor, 'department'));
        $this->assertFalse(DataScope::canViewStudent($supervisor, $student));

        $students = User::query();
        DataScope::applyToStudents($students, $supervisor);

        $this->assertSame(0, $students->count());
    }
}
