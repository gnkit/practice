<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Models\Diary;
use App\Models\User;
use App\Support\DataScope;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DepartmentStaffTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $staff;

    private User $studentA;

    private User $studentB;

    private Diary $diaryA;

    private Diary $diaryB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');

        $tutor = $this->userWithRole('teacher');
        $this->studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $this->studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');
        $this->diaryA = $this->reportDiary($this->studentA, $tutor);
        $this->diaryB = $this->reportDiary($this->studentB, $tutor);

        $this->staff = $this->userWithRole('department_staff', [
            'department_id' => $departmentA->id,
        ]);
    }

    public function test_department_staff_reads_only_own_department(): void
    {
        $this->assertTrue(DataScope::canViewUser($this->staff, $this->studentA));
        $this->assertFalse(DataScope::canViewUser($this->staff, $this->studentB));
        // Orders are a shared staff reference for holders of orders.manage.
        $this->assertTrue(DataScope::canViewOrder($this->staff, $this->diaryA->assignment->order));
        $this->assertTrue(DataScope::canViewOrder($this->staff, $this->diaryB->assignment->order));
        $this->assertTrue(DataScope::canViewDiary($this->staff, $this->diaryA));
        $this->assertFalse(DataScope::canViewDiary($this->staff, $this->diaryB));

        $ids = array_column(
            $this->actingAs($this->staff)->getJson('/api/v1/users')->assertOk()->json('data'),
            'id',
        );

        $this->assertContains($this->studentA->id, $ids);
        $this->assertNotContains($this->studentB->id, $ids);

        $this->actingAs($this->staff)
            ->getJson("/api/v1/users/{$this->studentB->id}")
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->diaryA->id);

        $this->actingAs($this->staff)
            ->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_department_staff_has_scoped_writes_only(): void
    {
        $this->actingAs($this->staff)
            ->patchJson("/api/v1/users/{$this->studentA->id}", ['last_name' => 'Петров'])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->postJson('/api/v1/users', [
                'iin' => '990101300199',
                'last_name' => 'Новый',
                'first_name' => 'Студент',
                'roles' => ['student'],
            ])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->postJson('/api/v1/roles', ['name' => 'auditor'])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->postJson('/api/v1/orders', ['number' => 'D-1'])
            ->assertCreated();

        $this->actingAs($this->staff)
            ->patchJson("/api/v1/diaries/{$this->diaryA->id}", [
                'starts_on' => '2026-01-05',
                'ends_on' => '2026-01-11',
            ])
            ->assertForbidden();

        $this->actingAs($this->staff)
            ->patchJson("/api/v1/diaries/{$this->diaryB->id}", [
                'starts_on' => '2026-01-05',
                'ends_on' => '2026-01-11',
            ])
            ->assertForbidden();
    }
}
