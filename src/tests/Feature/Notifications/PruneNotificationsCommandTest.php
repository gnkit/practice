<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\NotificationOutbox;
use App\Models\User;
use App\Notifications\SlaDigestNotification;
use App\Notifications\WeekCheckedNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class PruneNotificationsCommandTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->student = $this->userWithRole('student');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function event(): void
    {
        $this->student->notify(new WeekCheckedNotification(
            ['week' => 1, 'diary_id' => 1],
            '/diaries/1',
        ));
    }

    private function digest(string $date = '2026-12-05'): void
    {
        $this->student->notify(new SlaDigestNotification(
            ['student' => 1, 'school' => 0, 'pps' => 0, 'total' => 1],
            '/diaries',
            'sla:digest:'.$date,
        ));
    }

    public function test_sla_digests_are_pruned_after_fifteen_days(): void
    {
        CarbonImmutable::setTestNow('2026-11-10 12:00:00');
        $this->digest('2026-11-10');

        CarbonImmutable::setTestNow('2026-12-05 12:00:00');
        $this->digest('2026-12-05');

        $this->assertSame(0, Artisan::call('notifications:prune'));

        $this->assertSame(1, DatabaseNotification::query()
            ->where('notifiable_id', $this->student->id)
            ->count());
        $this->assertSame('sla:digest:2026-12-05', DatabaseNotification::query()
            ->where('notifiable_id', $this->student->id)
            ->firstOrFail()
            ->data['dedupe_key']);
    }

    public function test_read_and_unread_events_have_separate_retention(): void
    {
        CarbonImmutable::setTestNow('2026-09-01 12:00:00');
        $this->event();
        DatabaseNotification::query()
            ->where('notifiable_id', $this->student->id)
            ->update(['read_at' => now()]);

        CarbonImmutable::setTestNow('2026-09-20 12:00:00');
        $this->event();

        CarbonImmutable::setTestNow('2026-12-31 12:00:00');
        $this->assertSame(0, Artisan::call('notifications:prune'));

        // 121 days read (> 90) is deleted; 102 days unread (< 180) stays.
        $this->assertSame(1, DatabaseNotification::query()
            ->where('notifiable_id', $this->student->id)
            ->count());
        $this->assertNull(DatabaseNotification::query()
            ->where('notifiable_id', $this->student->id)
            ->firstOrFail()
            ->read_at);
    }

    public function test_old_unread_event_is_pruned_after_one_hundred_eighty_days(): void
    {
        CarbonImmutable::setTestNow('2026-06-01 12:00:00');
        $this->event();

        CarbonImmutable::setTestNow('2026-12-31 12:00:00');
        $this->assertSame(0, Artisan::call('notifications:prune'));

        $this->assertSame(0, DatabaseNotification::query()
            ->where('notifiable_id', $this->student->id)
            ->count());
    }

    public function test_keep_cap_removes_the_oldest_rows_per_user(): void
    {
        CarbonImmutable::setTestNow('2026-12-05 12:00:00');

        for ($i = 0; $i < 105; $i++) {
            $this->event();
        }

        $this->assertSame(105, DatabaseNotification::query()
            ->where('notifiable_id', $this->student->id)
            ->count());

        $this->assertSame(0, Artisan::call('notifications:prune', ['--keep' => 100]));

        $this->assertSame(100, DatabaseNotification::query()
            ->where('notifiable_id', $this->student->id)
            ->count());
    }

    public function test_outbox_sent_and_failed_rows_are_pruned_by_status_age(): void
    {
        CarbonImmutable::setTestNow('2026-10-01 12:00:00');
        $oldSent = $this->outbox('sent');
        $oldFailed = $this->outbox('failed');

        CarbonImmutable::setTestNow('2026-12-31 12:00:00');
        $freshSent = $this->outbox('sent');
        $freshFailed = $this->outbox('failed');

        $this->assertSame(0, Artisan::call('notifications:prune'));

        $this->assertDatabaseMissing('notification_outbox', ['id' => $oldSent->id]);
        $this->assertDatabaseMissing('notification_outbox', ['id' => $oldFailed->id]);
        $this->assertDatabaseHas('notification_outbox', ['id' => $freshSent->id]);
        $this->assertDatabaseHas('notification_outbox', ['id' => $freshFailed->id]);
    }

    private function outbox(string $status): NotificationOutbox
    {
        return NotificationOutbox::query()->create([
            'notification_class' => WeekCheckedNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $this->student->id,
            'payload' => [],
            'status' => $status,
            'attempts' => 0,
        ]);
    }
}
