<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Models\Institution;
use App\Models\Order;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DiaryListQueryBudgetTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_staff_diary_list_query_count_does_not_grow_with_diaries(): void
    {
        $admin = $this->userWithRole('admin');
        $order = Order::factory()->create();
        $institution = Institution::factory()->create();
        $student = $this->userWithRole('student');
        $tutor = $this->userWithRole('teacher');

        $this->reportDiary($student, $tutor, order: $order, institution: $institution);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $oneDiaryQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        foreach (range(2, 7) as $index) {
            $otherStudent = $this->userWithRole('student');
            $this->reportDiary($otherStudent, $tutor, order: $order, institution: $institution);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(7, 'data');
        $sevenDiaryQueries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(
            $oneDiaryQueries + 2,
            $sevenDiaryQueries,
            "Query count grew from {$oneDiaryQueries} to {$sevenDiaryQueries} for 7 diaries.",
        );
    }
}
