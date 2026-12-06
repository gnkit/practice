<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Enums\DiaryWeekStatus;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\Institution;
use App\Models\User;
use App\Notifications\FinalGradePublishedNotification;
use App\Notifications\SchoolConfirmedNotification;
use App\Notifications\WeekCheckedNotification;
use App\Notifications\WeekReturnedNotification;
use App\Notifications\WeekSubmittedNotification;
use App\Services\Diaries\DiarySchoolConfirmationService;
use App\Services\Diaries\DiaryService;
use App\Services\Diaries\DiaryWeekService;
use App\Services\Grades\FinalGradeService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class NotificationEventsTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $tutor;

    private User $student;

    private User $external;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->admin = $this->userWithRole('admin');
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->userWithRole('student');
        $this->external = $this->userWithRole('external_reviewer');
        $this->institution = Institution::factory()->create();
    }

    private function diary(string $startsOn, string $endsOn): Diary
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $this->student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        /** @var Diary $diary */
        $diary = app(DiaryService::class)->createForAssignment(
            $assignment,
            $startsOn,
            $endsOn,
            $this->admin,
        );

        $diary->reviewers()->firstOrCreate(['user_id' => $this->external->id]);

        return $diary->load(['reviewers.user', 'assignment.student']);
    }

    private function openDiary(): Diary
    {
        return $this->diary(
            CarbonImmutable::today()->subDays(2)->toDateString(),
            CarbonImmutable::today()->addDays(4)->toDateString(),
        );
    }

    private function draftWeek(Diary $diary): DiaryWeek
    {
        /** @var DiaryWeek $week */
        $week = $diary->weeks()->firstOrFail();
        $week->update(['report_path' => 'diaries/1/weeks/1/report/test.pdf']);

        return $week->refresh()->load('diary');
    }

    public function test_submit_notifies_reviewers_but_not_the_author(): void
    {
        Notification::fake();

        $diary = $this->openDiary();
        $week = $this->draftWeek($diary);

        app(DiaryWeekService::class)->submit($week, $this->student);

        Notification::assertSentTo($this->tutor, WeekSubmittedNotification::class);
        Notification::assertSentTo($this->external, WeekSubmittedNotification::class);
        Notification::assertNothingSentTo($this->student);

        Notification::assertSentTo(
            $this->tutor,
            WeekSubmittedNotification::class,
            function (WeekSubmittedNotification $notification) use ($diary): bool {
                $data = $notification->toDatabase($this->tutor);

                return $data['key'] === 'notifications.weekSubmitted'
                    && $data['url'] === '/diaries/'.$diary->id
                    && $data['params']['week'] === 1
                    && $data['params']['diary_id'] === $diary->id;
            },
        );

        $this->assertNotNull($week->refresh()->submitted_at);
        $this->assertSame(DiaryWeekStatus::Submitted, $week->status);
    }

    public function test_check_notifies_only_the_student_and_sets_checked_at(): void
    {
        Notification::fake();

        $diary = $this->openDiary();
        $week = $this->draftWeek($diary);
        $week->update(['status' => DiaryWeekStatus::Submitted->value]);

        app(DiaryWeekService::class)->check($week->refresh(), 'Хорошо', $this->tutor);

        Notification::assertSentTo(
            $this->student,
            WeekCheckedNotification::class,
            function (WeekCheckedNotification $notification): bool {
                return ! array_key_exists(
                    'student',
                    $notification->toDatabase($this->student)['params'],
                );
            },
        );
        Notification::assertNothingSentTo($this->tutor);
        Notification::assertNothingSentTo($this->external);

        $updated = $week->refresh();
        $this->assertNotNull($updated->checked_at);
        $this->assertSame(DiaryWeekStatus::Checked, $updated->status);
    }

    public function test_return_notifies_the_student_and_clears_checked_at(): void
    {
        Notification::fake();

        $diary = $this->openDiary();
        $week = $this->draftWeek($diary);
        $week->update([
            'status' => DiaryWeekStatus::Checked->value,
            'checked_at' => CarbonImmutable::now(),
        ]);

        app(DiaryWeekService::class)->returnWeek(
            $week->refresh(),
            'Доработать',
            CarbonImmutable::today()->addDays(3),
            $this->tutor,
        );

        Notification::assertSentTo($this->student, WeekReturnedNotification::class);
        Notification::assertNothingSentTo($this->tutor);

        $updated = $week->refresh();
        $this->assertNull($updated->checked_at);
        $this->assertSame(DiaryWeekStatus::Draft, $updated->status);
    }

    public function test_first_school_confirmation_notifies_student_and_reviewers_except_actor(): void
    {
        Notification::fake();

        $diary = $this->openDiary();
        $week = $this->draftWeek($diary);
        $week->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($this->external);
        app(DiarySchoolConfirmationService::class)->update($week->refresh(), null, $this->external);

        Notification::assertSentTo($this->student, SchoolConfirmedNotification::class);
        Notification::assertSentTo($this->tutor, SchoolConfirmedNotification::class);
        Notification::assertNothingSentTo($this->external);

        Notification::fake();
        app(DiarySchoolConfirmationService::class)->update($week->refresh(), 'Уточнение', $this->external);
        Notification::assertNothingSentTo($this->student);
        Notification::assertNothingSentTo($this->tutor);
    }

    public function test_two_first_confirmations_send_only_one_school_event(): void
    {
        Notification::fake();

        $diary = $this->openDiary();
        $week = $this->draftWeek($diary);
        $week->update(['status' => DiaryWeekStatus::Submitted->value]);

        $secondExternal = $this->userWithRole('external_reviewer');
        $diary->reviewers()->create(['user_id' => $secondExternal->id]);
        $diary->load('reviewers.user');

        $this->actingAs($this->external);
        app(DiarySchoolConfirmationService::class)->update($week->refresh(), null, $this->external);

        $this->actingAs($secondExternal);
        app(DiarySchoolConfirmationService::class)->update($week->refresh(), null, $secondExternal);

        Notification::assertSentToTimes($this->student, SchoolConfirmedNotification::class, 1);
        Notification::assertSentToTimes($this->tutor, SchoolConfirmedNotification::class, 1);
        // The second representative hears about the first confirmation, but
        // their own first confirmation sends nothing new.
        Notification::assertSentToTimes($secondExternal, SchoolConfirmedNotification::class, 1);
        Notification::assertNothingSentTo($this->external);
    }

    public function test_publish_notifies_the_student(): void
    {
        Notification::fake();

        $yesterday = CarbonImmutable::yesterday()->toDateString();
        $diary = $this->diary($yesterday, $yesterday);
        $diary->weeks()->firstOrFail()->update(['status' => DiaryWeekStatus::Checked->value]);
        $diary->reviewers()->each(fn ($reviewer) => $reviewer->update(['grade' => 75]));

        app(FinalGradeService::class)->publish($diary->refresh()->load('reviewers', 'weeks'), $this->admin);

        Notification::assertSentTo($this->student, FinalGradePublishedNotification::class);
        Notification::assertNothingSentTo($this->tutor);
        Notification::assertNothingSentTo($this->external);
    }

    public function test_rolled_back_action_creates_no_notification(): void
    {
        Notification::fake();

        $diary = $this->openDiary();
        $week = $this->draftWeek($diary);

        try {
            DB::transaction(function () use ($week): void {
                app(DiaryWeekService::class)->submit($week, $this->student);

                throw new RuntimeException('rollback');
            });
        } catch (RuntimeException) {
            // Expected: the after-commit callback must be discarded.
        }

        Notification::assertNothingSentTo($this->tutor);
        Notification::assertNothingSentTo($this->external);
        Notification::assertNothingSentTo($this->student);
    }
}
