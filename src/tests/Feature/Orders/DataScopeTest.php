<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Role;
use App\Models\User;
use App\Models\UserScope;
use App\Support\DataScope;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DataScopeTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->admin = $this->userWithRole('admin');
    }

    public function test_admin_with_scope_is_global(): void
    {
        [$faculty] = $this->academicUnit('Факультет А');

        UserScope::query()->create([
            'user_id' => $this->admin->id,
            'scope_type' => 'faculty',
            'scope_id' => $faculty->id,
        ]);

        $this->assertTrue(DataScope::isGlobal($this->admin));
        $this->assertFalse(DataScope::isScoped($this->admin));
    }

    public function test_umo_and_ccibp_are_global(): void
    {
        foreach (['umo', 'ccibp'] as $role) {
            $user = $this->userWithRole($role);

            $this->assertTrue(DataScope::isGlobal($user), $role.' should be global');
            $this->assertFalse(DataScope::isScoped($user), $role.' should not be scoped');
        }
    }

    public function test_dean_without_scope_is_scoped_and_cannot_view_students(): void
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

        $dean = $this->userWithRole('dean');
        UserScope::query()->create([
            'user_id' => $dean->id,
            'scope_type' => 'faculty',
            'scope_id' => $facultyA->id,
        ]);

        $this->assertFalse(DataScope::isGlobal($dean));
        $this->assertTrue(DataScope::isScoped($dean));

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

        $this->assertSame([$studentA->id], $students->pluck('id')->all());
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

        $head = $this->userWithRole('department_head');
        UserScope::query()->create([
            'user_id' => $head->id,
            'scope_type' => 'department',
            'scope_id' => $departmentB->id,
        ]);

        $this->assertFalse(DataScope::isGlobal($head));
        $this->assertTrue(DataScope::isScoped($head));

        $this->assertFalse(DataScope::canViewStudent($head, $studentA));
        $this->assertTrue(DataScope::canViewStudent($head, $studentB));

        $this->assertFalse(DataScope::canViewAssignment($head, $diaryA->assignment));
        $this->assertTrue(DataScope::canViewAssignment($head, $diaryB->assignment));

        $this->assertFalse(DataScope::canViewDiary($head, $diaryA));
        $this->assertTrue(DataScope::canViewDiary($head, $diaryB));

        $this->assertFalse(DataScope::canViewOrder($head, $diaryA->assignment->order));
        $this->assertTrue(DataScope::canViewOrder($head, $diaryB->assignment->order));
    }

    public function test_custom_role_with_scope_is_scoped(): void
    {
        [$faculty] = $this->academicUnit('Факультет А');

        Role::findOrCreate('faculty_supervisor', 'web');
        $supervisor = $this->userWithRole('faculty_supervisor');
        UserScope::query()->create([
            'user_id' => $supervisor->id,
            'scope_type' => 'faculty',
            'scope_id' => $faculty->id,
        ]);

        $this->assertTrue(DataScope::isScoped($supervisor));
        $this->assertFalse(DataScope::isGlobal($supervisor));
        $this->assertSame([$faculty->id], DataScope::scopeIds($supervisor, 'faculty'));
    }

    public function test_custom_role_without_scope_is_global(): void
    {
        Role::findOrCreate('staff_member', 'web');
        $staff = $this->userWithRole('staff_member');

        $this->assertTrue(DataScope::isGlobal($staff));
        $this->assertFalse(DataScope::isScoped($staff));
    }
}
