<?php

declare(strict_types=1);

namespace Tests\Feature\Sla;

use App\Enums\DiaryWeekStatus;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\Institution;
use App\Models\User;
use App\Notifications\SlaDigestNotification;
use App\Services\Sla\SlaService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class SlaCommandTest extends TestCase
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
        Mail::fake();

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

    public function test_one_digest_per_user_per_day_is_created_and_updated(): void
    {
        $this->makeWeek([
            'status' => DiaryWeekStatus::Submitted->value,
            'submitted_at' => $this->at('2026-12-04 10:00:00'),
        ]);

        CarbonImmutable::setTestNow($this->at('2026-12-08 12:00:00'));

        $this->assertSame(0, Artisan::call('notifications:sla'));
        $this->assertSame(0, Artisan::call('notifications:sla'));

        $this->assertSame(1, DatabaseNotification::query()
            ->where('notifiable_id', $this->external->id)
            ->where('type', SlaDigestNotification::class)
            ->count());
        $this->assertSame(1, DatabaseNotification::query()
            ->where('notifiable_id', $this->tutor->id)
            ->where('type', SlaDigestNotification::class)
            ->count());

        /** @var DatabaseNotification $notification */
        $notification = DatabaseNotification::query()
            ->where('notifiable_id', $this->tutor->id)
            ->firstOrFail();

        $this->assertSame('notifications.slaDigest', $notification->data['key']);
        $this->assertSame('sla:digest:2026-12-08', $notification->data['dedupe_key']);
        $this->assertSame('/diaries', $notification->data['url']);
        $this->assertSame(1, $notification->data['params']['pps']);
        $this->assertSame(0, $notification->data['params']['school']);
        $this->assertSame(1, $notification->data['params']['total']);

        CarbonImmutable::setTestNow($this->at('2026-12-10 12:00:00'));
        $this->assertSame(0, Artisan::call('notifications:sla'));
        $this->assertSame(0, Artisan::call('notifications:sla'));

        // One digest for the previous day and one for today, not one per run.
        $this->assertSame(2, DatabaseNotification::query()
            ->where('notifiable_id', $this->tutor->id)
            ->where('type', SlaDigestNotification::class)
            ->count());

        /** @var DatabaseNotification $latest */
        $latest = DatabaseNotification::query()
            ->where('notifiable_id', $this->tutor->id)
            ->orderByDesc('created_at')
            ->firstOrFail();

        $this->assertSame('sla:digest:2026-12-10', $latest->data['dedupe_key']);
        $this->assertSame(1, $latest->data['params']['pps']);

        Mail::assertNothingSent();
    }

    public function test_student_reminder_is_sent_for_an_overdue_draft_week(): void
    {
        $this->makeWeek([
            'status' => DiaryWeekStatus::Draft->value,
            'ends_on' => '2026-12-01',
        ]);

        CarbonImmutable::setTestNow($this->at('2026-12-06 12:00:00'));

        $this->assertSame(0, Artisan::call('notifications:sla'));

        $this->assertSame(1, DatabaseNotification::query()
            ->where('notifiable_id', $this->student->id)
            ->where('type', SlaDigestNotification::class)
            ->count());

        $this->assertSame(0, DatabaseNotification::query()
            ->where('notifiable_id', $this->tutor->id)
            ->count());
    }

    public function test_school_is_reminded_for_a_checked_week_until_it_confirms(): void
    {
        $week = $this->makeWeek([
            'status' => DiaryWeekStatus::Checked->value,
            'submitted_at' => $this->at('2026-12-04 10:00:00'),
        ]);

        CarbonImmutable::setTestNow($this->at('2026-12-20 12:00:00'));

        $this->assertSame(0, Artisan::call('notifications:sla'));

        $this->assertSame(1, DatabaseNotification::query()
            ->where('notifiable_id', $this->external->id)
            ->where('type', SlaDigestNotification::class)
            ->count());

        // PPS is done once the week is checked, so the tutor gets no reminder.
        $this->assertSame(0, DatabaseNotification::query()
            ->where('notifiable_id', $this->tutor->id)
            ->count());

        $week->schoolConfirmations()->create(['user_id' => $this->external->id]);

        $this->assertSame(0, Artisan::call('notifications:sla'));
        $this->assertSame(1, DatabaseNotification::query()
            ->where('notifiable_id', $this->external->id)
            ->count());
    }

    public function test_command_is_safe_on_an_empty_database(): void
    {
        $this->assertSame(0, Artisan::call('notifications:sla'));
        $this->assertSame(0, DatabaseNotification::query()->count());
    }

    public function test_large_fixture_does_not_load_every_unpublished_week(): void
    {
        CarbonImmutable::setTestNow($this->at('2026-12-10 12:00:00'));

        $institution = Institution::factory()->create();
        $assignment = Assignment::factory()->create([
            'student_id' => $this->student->id,
            'institution_id' => $institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        /** @var Diary $diary */
        $diary = Diary::factory()->create([
            'assignment_id' => $assignment->id,
            'starts_on' => '2027-01-07',
            'ends_on' => '2027-10-01',
        ]);

        $diary->reviewers()->create(['user_id' => $this->tutor->id]);
        $diary->reviewers()->create(['user_id' => $this->external->id]);

        // 501 unpublished drafts outside the horizon: the old whereHas()
        // loaded them in two chunk pages before filtering statuses.
        for ($number = 1; $number <= 501; $number++) {
            DiaryWeek::factory()->create([
                'diary_id' => $diary->id,
                'number' => $number,
                'starts_on' => '2027-01-07',
                'ends_on' => '2027-01-13',
            ]);
        }

        $retrieved = 0;
        DiaryWeek::retrieved(static function () use (&$retrieved): void {
            $retrieved++;
        });

        DB::enableQueryLog();
        $this->assertSame(0, Artisan::call('notifications:sla'));
        $weekQueries = count(array_filter(
            DB::getQueryLog(),
            static fn (array $query): bool => str_contains($query['query'], 'diary_weeks'),
        ));
        DB::disableQueryLog();

        // One empty candidate query: no chunk page and no per-week relation
        // load. The old candidate query needed 500 + 1 + empty pages.
        $this->assertSame(0, $retrieved);
        $this->assertSame(1, $weekQueries);
        $this->assertStringContainsString('weeks=0', Artisan::output());
        $this->assertSame(0, DatabaseNotification::query()->count());
    }

    public function test_future_draft_is_not_loaded_as_an_sla_candidate(): void
    {
        $this->makeWeek([
            'status' => DiaryWeekStatus::Draft->value,
            'ends_on' => '2026-12-09',
        ]);
        $this->makeWeek([
            'status' => DiaryWeekStatus::Draft->value,
            'ends_on' => '2027-01-07',
        ]);

        CarbonImmutable::setTestNow($this->at('2026-12-10 12:00:00'));

        $retrieved = 0;
        DiaryWeek::retrieved(static function () use (&$retrieved): void {
            $retrieved++;
        });

        $this->assertSame(0, Artisan::call('notifications:sla'));

        $this->assertSame(1, $retrieved);
        $this->assertStringContainsString('weeks=1', Artisan::output());
        $this->assertSame(1, DatabaseNotification::query()
            ->where('notifiable_id', $this->student->id)
            ->where('type', SlaDigestNotification::class)
            ->count());
    }

    public function test_published_diary_weeks_are_not_sla_candidates(): void
    {
        $week = $this->makeWeek([
            'status' => DiaryWeekStatus::Checked->value,
            'submitted_at' => $this->at('2026-12-04 10:00:00'),
        ]);

        $week->diary?->update(['final_grade' => 85]);

        CarbonImmutable::setTestNow($this->at('2026-12-10 12:00:00'));

        $retrieved = 0;
        DiaryWeek::retrieved(static function () use (&$retrieved): void {
            $retrieved++;
        });

        $this->assertSame(0, Artisan::call('notifications:sla'));

        $this->assertSame(0, $retrieved);
        $this->assertStringContainsString('weeks=0', Artisan::output());
        $this->assertSame(0, DatabaseNotification::query()->count());
    }
}
