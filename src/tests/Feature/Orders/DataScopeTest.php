<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Diary;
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

    public function test_admin_and_umo_see_every_module(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB);
        $diaryB = $this->reportDiary($studentB, $tutor);

        foreach (['admin', 'umo'] as $role) {
            $viewer = $this->userWithRole($role);

            $this->assertTrue(DataScope::canViewUser($viewer, $studentB), $role);
            $this->assertTrue(DataScope::canViewOrder($viewer, $diaryB->assignment->order), $role);
            $this->assertTrue(DataScope::canViewAssignment($viewer, $diaryB->assignment), $role);
            $this->assertTrue(DataScope::canViewDiary($viewer, $diaryB), $role);
        }
    }

    public function test_ccibp_sees_all_domain_rows_but_not_users(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $tutor = $this->userWithRole('teacher');
        $student = $this->reportStudent($faculty, $department, $group);
        $diary = $this->reportDiary($student, $tutor);

        $ccibp = $this->userWithRole('ccibp');

        $this->assertTrue(DataScope::canViewOrder($ccibp, $diary->assignment->order));
        $this->assertTrue(DataScope::canViewAssignment($ccibp, $diary->assignment));
        $this->assertTrue(DataScope::canViewDiary($ccibp, $diary));
        $this->assertFalse(DataScope::canViewUser($ccibp, $student));
    }

    public function test_dean_without_faculty_sees_nothing(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $student = $this->reportStudent($faculty, $department, $group);

        $dean = $this->userWithRole('dean');

        $this->assertSame([], DataScope::facultyIds($dean));
        $this->assertSame([], DataScope::departmentIds($dean));
        $this->assertFalse(DataScope::canViewUser($dean, $student));

        $students = User::query();
        DataScope::applyToUsers($students, $dean);

        $this->assertSame(0, $students->count());
    }

    public function test_dean_with_faculty_sees_only_own_faculty(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $diaryA = $this->reportDiary($studentA, $tutor);
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');
        $diaryB = $this->reportDiary($studentB, $tutor);

        $dean = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);

        $this->assertSame([$facultyA->id], DataScope::facultyIds($dean));
        $this->assertSame([], DataScope::departmentIds($dean));

        $this->assertTrue(DataScope::canViewUser($dean, $studentA));
        $this->assertFalse(DataScope::canViewUser($dean, $studentB));
        $this->assertTrue(DataScope::canViewOrder($dean, $diaryA->assignment->order));
        $this->assertFalse(DataScope::canViewOrder($dean, $diaryB->assignment->order));
        $this->assertTrue(DataScope::canViewAssignment($dean, $diaryA->assignment));
        $this->assertFalse(DataScope::canViewAssignment($dean, $diaryB->assignment));
        $this->assertTrue(DataScope::canViewDiary($dean, $diaryA));
        $this->assertFalse(DataScope::canViewDiary($dean, $diaryB));
    }

    public function test_department_head_with_department_sees_only_own_department(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $diaryA = $this->reportDiary($studentA, $tutor);
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');
        $diaryB = $this->reportDiary($studentB, $tutor);

        $head = $this->userWithRole('department_head', ['department_id' => $departmentB->id]);

        $this->assertSame([], DataScope::facultyIds($head));
        $this->assertSame([$departmentB->id], DataScope::departmentIds($head));

        $this->assertFalse(DataScope::canViewUser($head, $studentA));
        $this->assertTrue(DataScope::canViewUser($head, $studentB));
        $this->assertFalse(DataScope::canViewOrder($head, $diaryA->assignment->order));
        $this->assertTrue(DataScope::canViewOrder($head, $diaryB->assignment->order));
        $this->assertFalse(DataScope::canViewDiary($head, $diaryA));
        $this->assertTrue(DataScope::canViewDiary($head, $diaryB));
    }

    public function test_users_view_all_is_scoped_per_module(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA);
        $diaryA = $this->reportDiary($studentA, $tutor);
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB);
        $diaryB = $this->reportDiary($studentB, $tutor);

        $dean = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);
        $dean->givePermissionTo('users.view_all');

        $this->assertTrue(DataScope::canViewUser($dean, $studentB));
        $this->assertFalse(DataScope::canViewOrder($dean, $diaryB->assignment->order));
        $this->assertFalse(DataScope::canViewDiary($dean, $diaryB));
    }

    public function test_orders_view_all_is_scoped_per_module(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA);
        $diaryA = $this->reportDiary($studentA, $tutor);
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB);
        $diaryB = $this->reportDiary($studentB, $tutor);

        $dean = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);
        $dean->givePermissionTo('orders.view_all');

        $this->assertTrue(DataScope::canViewOrder($dean, $diaryB->assignment->order));
        $this->assertTrue(DataScope::canViewAssignment($dean, $diaryB->assignment));
        $this->assertFalse(DataScope::canViewUser($dean, $studentB));
        $this->assertFalse(DataScope::canViewDiary($dean, $diaryB));
    }

    public function test_diaries_view_all_is_scoped_per_module(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA);
        $diaryA = $this->reportDiary($studentA, $tutor);
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB);
        $diaryB = $this->reportDiary($studentB, $tutor);

        $head = $this->userWithRole('department_head', ['department_id' => $departmentB->id]);
        $head->givePermissionTo('diaries.view_all');

        $this->assertTrue(DataScope::canViewDiary($head, $diaryA));
        $this->assertFalse(DataScope::canViewUser($head, $studentA));
    }

    public function test_student_with_users_view_all_sees_all_users(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA);
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB);

        $student = $this->userWithRole('student', ['group_id' => $groupA->id]);
        $student->givePermissionTo(['users.view', 'users.view_all']);

        $this->assertTrue(DataScope::canViewUser($student, $studentB));
        $this->assertTrue(DataScope::canViewUser($student, $studentA));
    }

    public function test_student_with_orders_view_all_sees_all_orders(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA);
        $diaryA = $this->reportDiary($studentA, $tutor);
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB);
        $diaryB = $this->reportDiary($studentB, $tutor);

        $student = $this->userWithRole('student', ['group_id' => $groupA->id]);
        $student->givePermissionTo(['orders.view', 'orders.view_all']);

        $this->assertTrue(DataScope::canViewOrder($student, $diaryB->assignment->order));
        $this->assertFalse(DataScope::canViewUser($student, $studentB));
    }

    public function test_custom_role_without_view_all_is_scoped_by_placement(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA);
        $diaryA = $this->reportDiary($studentA, $tutor);
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB);
        $diaryB = $this->reportDiary($studentB, $tutor);

        $role = Role::findOrCreate('faculty_supervisor', 'web');
        $role->syncPermissions(['users.view', 'orders.view', 'diaries.view']);
        $supervisor = $this->userWithRole('faculty_supervisor', ['faculty_id' => $facultyA->id]);

        $this->assertTrue(DataScope::canViewUser($supervisor, $studentA));
        $this->assertFalse(DataScope::canViewUser($supervisor, $studentB));
        $this->assertTrue(DataScope::canViewOrder($supervisor, $diaryA->assignment->order));
        $this->assertFalse(DataScope::canViewOrder($supervisor, $diaryB->assignment->order));
        $this->assertTrue(DataScope::canViewDiary($supervisor, $diaryA));
        $this->assertFalse(DataScope::canViewDiary($supervisor, $diaryB));
    }

    public function test_custom_role_without_placement_sees_nothing(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $tutor = $this->userWithRole('teacher');
        $student = $this->reportStudent($faculty, $department, $group);
        $diary = $this->reportDiary($student, $tutor);

        $role = Role::findOrCreate('faculty_supervisor', 'web');
        $role->syncPermissions(['users.view', 'orders.view', 'diaries.view']);
        $supervisor = $this->userWithRole('faculty_supervisor');

        $this->assertFalse(DataScope::canViewUser($supervisor, $student));
        $this->assertFalse(DataScope::canViewOrder($supervisor, $diary->assignment->order));
        $this->assertFalse(DataScope::canViewDiary($supervisor, $diary));

        $students = User::query();
        DataScope::applyToUsers($students, $supervisor);

        $this->assertSame(0, $students->count());
    }

    public function test_reports_view_all_is_per_module(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $tutor = $this->userWithRole('teacher');

        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA);
        $this->reportDiary($studentA, $tutor);
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB);
        $this->reportDiary($studentB, $tutor);

        $role = Role::findOrCreate('report_supervisor', 'web');
        $role->syncPermissions(['reports.view', 'reports.view_all']);

        $withAll = $this->userWithRole('report_supervisor');
        $allReports = Diary::query();
        DataScope::applyToReports($allReports, $withAll);
        $this->assertSame(2, $allReports->count());

        $roleWithoutAll = Role::findOrCreate('report_scoped', 'web');
        $roleWithoutAll->syncPermissions(['reports.view']);
        $scoped = $this->userWithRole('report_scoped', ['faculty_id' => $facultyA->id]);
        $scopedReports = Diary::query();
        DataScope::applyToReports($scopedReports, $scoped);
        $this->assertSame(1, $scopedReports->count());
    }
}
