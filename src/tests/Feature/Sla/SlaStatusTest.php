<?php

declare(strict_types=1);

namespace Tests\Feature\Sla;

use App\Enums\DiaryWeekStatus;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\Institution;
use App\Models\User;
use App\Services\Sla\SlaService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class SlaStatusTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private User $student;

    private User $tutor;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->student = $this->userWithRole('student');
        $this->tutor = $this->userWithRole('teacher');
        $this->external = $this->userWithRole('external_reviewer');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $weekAttributes
     */
    private function makeWeek(array $weekAttributes = []): DiaryWeek
    {
        $institution = Institution::factory()->create();

        $assignment = Assignment::factory()->create([
            'student_id' => $this->student->id,
            'institution_id' => $institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        /** @var Diary $diary */
        $diary = Diary::factory()->create([
            'assignment_id' => $assignment->id,
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-04',
        ]);

        $diary->reviewers()->create(['user_id' => $this->tutor->id]);
        $diary->reviewers()->create(['user_id' => $this->external->id]);

        /** @var DiaryWeek $week */
        $week = DiaryWeek::factory()->create(array_merge([
            'diary_id' => $diary->id,
            'number' => 1,
            'starts_on' => '2026-12-01',
            'ends_on' => '2026-12-04',
        ], $weekAttributes));

        return $week->load('diary');
    }

    private function at(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, SlaService::TIMEZONE);
    }

    public function test_student_deadline_is_week_end_plus_one_day_at_2359(): void
    {
        $week = $this->makeWeek();
        $sla = app(SlaService::class);

        CarbonImmutable::setTestNow($this->at('2026-12-04 12:00:00'));
        $this->assertSame(SlaService::ON_TIME, $sla->statuses($week)['student']);
        $this->assertSame(
            '2026-12-05 23:59:59',
            $sla->deadline($week, 'student')?->format('Y-m-d H:i:s'),
        );

        CarbonImmutable::setTestNow($this->at('2026-12-05 12:00:00'));
        $this->assertSame(SlaService::DUE_SOON, $sla->statuses($week)['student']);

        CarbonImmutable::setTestNow($this->at('2026-12-06 12:00:00'));
        $this->assertSame(SlaService::OVERDUE, $sla->statuses($week)['student']);

        $week->update(['status' => DiaryWeekStatus::Submitted->value]);
        $this->assertSame(SlaService::DONE, $sla->statuses($week->refresh())['student']);
    }

    public function test_an_earlier_extension_does_not_shorten_the_natural_deadline(): void
    {
        $week = $this->makeWeek([
            'submission_open_until' => '2026-12-04',
        ]);

        CarbonImmutable::setTestNow($this->at('2026-12-05 12:00:00'));

        $this->assertSame(SlaService::DUE_SOON, app(SlaService::class)->statuses($week)['student']);
        $this->assertSame(
            '2026-12-05 23:59:59',
            app(SlaService::class)->deadline($week, 'student')?->format('Y-m-d H:i:s'),
        );
    }

    public function test_workdays_skip_the_weekend_and_due_soon_is_one_workday(): void
    {
        $week = $this->makeWeek([
            'status' => DiaryWeekStatus::Submitted->value,
            // Friday 10:00 + 3 working days = Wednesday 10:00.
            'submitted_at' => $this->at('2026-12-04 10:00:00'),
        ]);
        $sla = app(SlaService::class);

        $this->assertSame(
            '2026-12-09 10:00:00',
            $sla->deadline($week, 'school')?->format('Y-m-d H:i:s'),
        );
        $this->assertSame(
            '2026-12-09 10:00:00',
            $sla->deadline($week, 'pps')?->format('Y-m-d H:i:s'),
        );

        CarbonImmutable::setTestNow($this->at('2026-12-07 12:00:00'));
        $this->assertSame(SlaService::ON_TIME, $sla->statuses($week)['school']);

        CarbonImmutable::setTestNow($this->at('2026-12-08 12:00:00'));
        $this->assertSame(SlaService::DUE_SOON, $sla->statuses($week)['school']);
        $this->assertSame(SlaService::DUE_SOON, $sla->statuses($week)['pps']);

        CarbonImmutable::setTestNow($this->at('2026-12-10 12:00:00'));
        $this->assertSame(SlaService::OVERDUE, $sla->statuses($week)['school']);
        $this->assertSame(SlaService::OVERDUE, $sla->statuses($week)['pps']);
    }

    public function test_confirmation_marks_school_done_and_moves_the_pps_deadline(): void
    {
        $week = $this->makeWeek([
            'status' => DiaryWeekStatus::Submitted->value,
            'submitted_at' => $this->at('2026-12-04 10:00:00'),
        ]);

        $confirmation = $week->schoolConfirmations()->create([
            'user_id' => $this->external->id,
        ]);
        // created_at is not fillable; force it to a known working-day instant.
        $confirmation->forceFill([
            'created_at' => $this->at('2026-12-07 10:00:00'),
            'updated_at' => $this->at('2026-12-07 10:00:00'),
        ])->save();

        $sla = app(SlaService::class);

        CarbonImmutable::setTestNow($this->at('2026-12-11 12:00:00'));

        // Done wins over overdue.
        $this->assertSame(SlaService::DONE, $sla->statuses($week)['school']);
        $this->assertSame(
            '2026-12-10 10:00:00',
            $sla->deadline($week, 'pps')?->format('Y-m-d H:i:s'),
        );
        $this->assertSame(SlaService::OVERDUE, $sla->statuses($week)['pps']);

        $week->update(['status' => DiaryWeekStatus::Checked->value]);
        $this->assertSame(SlaService::DONE, $sla->statuses($week->refresh())['pps']);
    }

    public function test_missing_transition_timestamps_are_not_counted(): void
    {
        $week = $this->makeWeek([
            'status' => DiaryWeekStatus::Submitted->value,
            'submitted_at' => null,
        ]);

        CarbonImmutable::setTestNow($this->at('2026-12-20 12:00:00'));

        $statuses = app(SlaService::class)->statuses($week);

        $this->assertSame(SlaService::ON_TIME, $statuses['school']);
        $this->assertSame(SlaService::ON_TIME, $statuses['pps']);
    }

    public function test_diary_without_school_representative_has_no_school_sla(): void
    {
        $week = $this->makeWeek([
            'status' => DiaryWeekStatus::Submitted->value,
            'submitted_at' => $this->at('2026-12-04 10:00:00'),
        ]);

        $week->diary->reviewers()->where('user_id', $this->external->id)->delete();

        CarbonImmutable::setTestNow($this->at('2026-12-20 12:00:00'));

        $this->assertSame(
            SlaService::ON_TIME,
            app(SlaService::class)->statuses($week->refresh())['school'],
        );
    }

    public function test_published_diary_is_done_for_every_responsibility(): void
    {
        $week = $this->makeWeek([
            'status' => DiaryWeekStatus::Checked->value,
            'submitted_at' => $this->at('2026-12-04 10:00:00'),
        ]);

        $week->diary->update(['final_grade' => 85]);

        // The school never confirmed and the deadlines are long past.
        CarbonImmutable::setTestNow($this->at('2026-12-20 12:00:00'));

        $statuses = app(SlaService::class)->statuses($week->refresh()->load('diary'));

        $this->assertSame(SlaService::DONE, $statuses['student']);
        $this->assertSame(SlaService::DONE, $statuses['school']);
        $this->assertSame(SlaService::DONE, $statuses['pps']);
    }

    public function test_returned_draft_has_no_school_or_pps_sla(): void
    {
        $week = $this->makeWeek([
            'status' => DiaryWeekStatus::Draft->value,
            'submitted_at' => $this->at('2026-12-04 10:00:00'),
            'checked_at' => null,
        ]);

        CarbonImmutable::setTestNow($this->at('2026-12-20 12:00:00'));

        $sla = app(SlaService::class);
        $statuses = $sla->statuses($week->refresh()->load('diary'));

        $this->assertSame(SlaService::OVERDUE, $statuses['student']);
        $this->assertSame(SlaService::ON_TIME, $statuses['school']);
        $this->assertSame(SlaService::ON_TIME, $statuses['pps']);
        $this->assertNull($sla->deadline($week, 'school'));
        $this->assertNull($sla->deadline($week, 'pps'));
    }
}
