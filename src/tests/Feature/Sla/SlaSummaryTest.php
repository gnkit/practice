<?php

declare(strict_types=1);

namespace Tests\Feature\Sla;

use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\Faculty;
use App\Models\Institution;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class SlaSummaryTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private Faculty $faculty;

    private User $student;

    private User $foreignStudent;

    private User $dean;

    private User $tutor;

    private User $external;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-10 12:00:00', 'Asia/Almaty'));

        $this->faculty = Faculty::factory()->create();
        $this->student = $this->userWithRole('student', ['faculty_id' => $this->faculty->id]);
        $this->foreignStudent = $this->userWithRole('student');
        $this->dean = $this->userWithRole('dean', ['faculty_id' => $this->faculty->id]);
        $this->tutor = $this->userWithRole('teacher');
        $this->external = $this->userWithRole('external_reviewer');
        $this->institution = Institution::factory()->create();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function diaryFor(User $student, bool $withExternal = false): Diary
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        /** @var Diary $diary */
        $diary = Diary::factory()->create([
            'assignment_id' => $assignment->id,
            'starts_on' => '2026-11-23',
            'ends_on' => '2026-12-01',
        ]);

        DiaryWeek::factory()->create([
            'diary_id' => $diary->id,
            'number' => 1,
            'starts_on' => '2026-11-23',
            'ends_on' => '2026-12-01',
        ]);

        if ($withExternal) {
            $diary->reviewers()->create(['user_id' => $this->external->id]);
        }

        return $diary;
    }

    public function test_counters_are_scoped_by_active_role_and_diary_visibility(): void
    {
        $this->diaryFor($this->student);
        $this->diaryFor($this->foreignStudent, true);

        $this->actingAs($this->student)
            ->getJson('/api/v1/sla/summary')
            ->assertOk()
            ->assertJsonPath('data.student.overdue', 1)
            ->assertJsonPath('data.school.overdue', 0)
            ->assertJsonPath('data.pps.overdue', 0);

        // The external reviewer sees only the diary they are assigned to.
        $this->actingAs($this->external)
            ->getJson('/api/v1/sla/summary')
            ->assertOk()
            ->assertJsonPath('data.student.overdue', 1);

        $this->actingAs($this->dean)
            ->getJson('/api/v1/sla/summary')
            ->assertOk()
            ->assertJsonPath('data.student.overdue', 1);

        $admin = $this->userWithRole('admin');
        $this->actingAs($admin)
            ->getJson('/api/v1/sla/summary')
            ->assertOk()
            ->assertJsonPath('data.student.overdue', 2);
    }

    public function test_summary_requires_diary_view_permission(): void
    {
        $user = $this->userWithPermissions(['users.view']);

        $this->actingAs($user)
            ->getJson('/api/v1/sla/summary')
            ->assertForbidden();
    }

    public function test_published_diary_is_done_and_not_counted(): void
    {
        $diary = $this->diaryFor($this->student, true);
        $diary->update(['final_grade' => 85]);

        $this->actingAs($this->student)
            ->getJson('/api/v1/sla/summary')
            ->assertOk()
            ->assertJsonPath('data.student.overdue', 0)
            ->assertJsonPath('data.school.overdue', 0)
            ->assertJsonPath('data.pps.overdue', 0);
    }

    public function test_returned_draft_is_counted_only_for_the_student(): void
    {
        $diary = $this->diaryFor($this->student, true);
        $diary->weeks()->firstOrFail()->update([
            'status' => 'draft',
            'submitted_at' => CarbonImmutable::parse('2026-12-04 10:00:00', 'Asia/Almaty'),
        ]);

        $this->actingAs($this->student)
            ->getJson('/api/v1/sla/summary')
            ->assertOk()
            ->assertJsonPath('data.student.overdue', 1)
            ->assertJsonPath('data.school.overdue', 0)
            ->assertJsonPath('data.pps.overdue', 0);
    }

    public function test_summary_does_not_query_week_relations_per_week(): void
    {
        foreach (range(1, 10) as $ignored) {
            $this->diaryFor($this->student);
        }

        $admin = $this->userWithRole('admin');

        DB::enableQueryLog();
        $this->actingAs($admin)
            ->getJson('/api/v1/sla/summary')
            ->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // Nested diary/assignment/reviewer data is eager-loaded once; without
        // it ten diaries would add dozens of repeated queries.
        $this->assertLessThan(25, $queries);
    }
}
