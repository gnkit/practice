<?php

declare(strict_types=1);

namespace Tests\Feature\Performance;

use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ListQueryBudgetTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_assignment_list_query_count_does_not_grow_per_row(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');
        $dean = $this->userWithRole('dean', ['faculty_id' => $faculty->id]);

        for ($i = 1; $i <= 20; $i++) {
            $student = $this->reportStudent($faculty, $department, $group, 'Студент'.$i);
            $this->reportDiary($student, $tutor);
        }

        $this->actingAs($dean);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/v1/assignments?per_page=20')->assertOk();

        $this->assertLessThan(40, count(DB::getQueryLog()), 'Assignment list has an N+1 query.');
    }

    public function test_student_diary_list_query_count_does_not_grow_per_row(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $tutor = $this->userWithRole('teacher');
        $student = $this->reportStudent($faculty, $department, $group);

        for ($i = 1; $i <= 20; $i++) {
            $this->reportDiary($student, $tutor);
        }

        $this->actingAs($student);
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/v1/diaries?per_page=20')->assertOk();

        $this->assertLessThan(30, count(DB::getQueryLog()), 'Diary list has an N+1 query.');
    }
}
