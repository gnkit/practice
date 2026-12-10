<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Jobs\SendNotificationOutboxJob;
use App\Models\NotificationOutbox;
use App\Models\User;
use App\Notifications\WeekCheckedNotification;
use App\Services\Notifications\PracticeNotificationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

final class NotificationRetryTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_a_failed_domain_notification_is_queued(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $student = $this->reportStudent($faculty, $department, $group);
        $tutor = $this->userWithRole('teacher');
        $diary = $this->reportDiary($student, $tutor);
        $week = $this->reportWeek($diary, 1, 'submitted');

        Notification::shouldReceive('send')->andThrow(new \RuntimeException('smtp down'));

        app(PracticeNotificationService::class)->weekChecked($week);

        $this->assertDatabaseHas('notification_outbox', [
            'notification_class' => WeekCheckedNotification::class,
            'notifiable_id' => $student->id,
            'status' => 'pending',
        ]);
    }

    public function test_it_retries_a_failed_notification_from_the_outbox(): void
    {
        $user = User::factory()->create();

        $outbox = NotificationOutbox::query()->create([
            'notification_class' => WeekCheckedNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'payload' => [
                'key' => 'notifications.weekChecked',
                'params' => ['week' => 1, 'diary_id' => 10],
                'url' => '/diaries/10',
            ],
            'status' => 'pending',
            'attempts' => 1,
            'error' => 'smtp timeout',
            'next_attempt_at' => now()->subMinute(),
        ]);

        Notification::fake();

        $this->assertSame(0, Artisan::call('notifications:retry-outbox'));

        $this->assertDatabaseHas('notification_outbox', [
            'id' => $outbox->id,
            'status' => 'sent',
            'attempts' => 1,
        ]);
        Notification::assertSentTo($user, WeekCheckedNotification::class);
    }

    public function test_outbox_survives_a_lost_post_commit_dispatch(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Инженерия');
        $student = $this->reportStudent($faculty, $department, $group);
        $tutor = $this->userWithRole('teacher');
        $diary = $this->reportDiary($student, $tutor);
        $week = $this->reportWeek($diary, 1, 'submitted');

        Queue::fake();
        Notification::fake();

        app(PracticeNotificationService::class)->weekChecked($week);

        // The row is written before the commit; the job is only a delivery
        // hint. Losing the dispatch must not lose the notification.
        $this->assertDatabaseHas('notification_outbox', [
            'notification_class' => WeekCheckedNotification::class,
            'notifiable_id' => $student->id,
            'status' => 'pending',
        ]);
        Queue::assertPushed(SendNotificationOutboxJob::class);

        $this->assertSame(0, Artisan::call('notifications:retry-outbox'));

        Notification::assertSentTo($student, WeekCheckedNotification::class);
        $this->assertDatabaseMissing('notification_outbox', [
            'notifiable_id' => $student->id,
            'status' => 'pending',
        ]);
    }

    public function test_a_failed_retry_is_scheduled_again(): void
    {
        $user = User::factory()->create();

        $outbox = NotificationOutbox::query()->create([
            'notification_class' => WeekCheckedNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'payload' => [
                'key' => 'notifications.weekChecked',
                'params' => [],
                'url' => '/diaries/10',
            ],
            'status' => 'pending',
        ]);

        Notification::shouldReceive('send')->andThrow(new \RuntimeException('smtp still down'));

        $this->assertSame(0, Artisan::call('notifications:retry-outbox'));

        $this->assertDatabaseHas('notification_outbox', [
            'id' => $outbox->id,
            'status' => 'pending',
            'attempts' => 1,
        ]);
        $this->assertNotNull($outbox->fresh()->next_attempt_at);
    }

    public function test_a_stale_sending_row_is_recovered(): void
    {
        $user = User::factory()->create();

        $outbox = NotificationOutbox::query()->create([
            'notification_class' => WeekCheckedNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'payload' => [
                'key' => 'notifications.weekChecked',
                'params' => ['week' => 1, 'diary_id' => 10],
                'url' => '/diaries/10',
            ],
            'status' => 'sending',
        ]);

        // Simulate a worker that died after claiming the row.
        NotificationOutbox::query()->whereKey($outbox->id)->update([
            'updated_at' => now()->subMinutes(30),
        ]);

        Notification::fake();
        Artisan::call('notifications:retry-outbox');

        Notification::assertSentTo($user, WeekCheckedNotification::class);
        $this->assertDatabaseHas('notification_outbox', [
            'id' => $outbox->id,
            'status' => 'sent',
        ]);
    }
}
