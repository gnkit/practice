<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Http\Middleware\ResolveActiveRole;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class MultiRoleScopeTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_active_role_selects_visibility_scope(): void
    {
        [$facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');

        $tutor = $this->userWithRole('teacher');
        $studentA = $this->reportStudent($facultyA, $departmentA, $groupA, 'Студент А');
        $studentB = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент Б');
        $studentC = $this->reportStudent($facultyB, $departmentB, $groupB, 'Студент В');

        $diaryA = $this->reportDiary($studentA, $tutor);
        $diaryB = $this->reportDiary($studentB, $tutor);
        $diaryC = $this->reportDiary($studentC, $tutor);

        /** @var User $multi */
        $multi = $this->userWithRole('teacher', ['department_id' => $departmentA->id]);
        $multi->assignRole('department_head');
        $this->reportReviewer($diaryB, $multi);

        $ids = array_column(
            $this->actingAs($multi)->getJson('/api/v1/diaries')->assertOk()->json('data'),
            'id',
        );

        sort($ids);

        $this->assertSame([$diaryA->id, $diaryB->id], $ids);
        $this->assertNotContains($diaryC->id, $ids);

        $this->actingAs($multi)
            ->getJson("/api/v1/diaries/{$diaryC->id}")
            ->assertForbidden();

        $teacherIds = array_column(
            $this->withSession([ResolveActiveRole::SESSION_KEY => 'teacher'])
                ->actingAs($multi)
                ->getJson('/api/v1/diaries')
                ->assertOk()
                ->json('data'),
            'id',
        );

        $this->assertSame([$diaryB->id], $teacherIds);

        $this->withSession([ResolveActiveRole::SESSION_KEY => 'teacher'])
            ->actingAs($multi)
            ->getJson("/api/v1/diaries/{$diaryA->id}")
            ->assertForbidden();
    }
}
