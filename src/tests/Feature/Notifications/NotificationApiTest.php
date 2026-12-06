<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\WeekCheckedNotification;
use App\Notifications\WeekSubmittedNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class NotificationApiTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private User $student;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        $this->student = $this->userWithRole('student');
        $this->other = $this->userWithRole('student');

        $this->student->notify(new WeekCheckedNotification(
            ['student' => 'Иванов Иван', 'week' => 1, 'diary_id' => 7],
            '/diaries/7',
        ));
        $this->student->notify(new WeekSubmittedNotification(
            ['student' => 'Иванов Иван', 'week' => 2, 'diary_id' => 7],
            '/diaries/7',
        ));
        $this->other->notify(new WeekCheckedNotification(['week' => 9], '/diaries/9'));
    }

    public function test_index_lists_only_own_notifications_and_unread_count(): void
    {
        $this->actingAs($this->student)
            ->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.unread', 2)
            ->assertJsonFragment(['key' => 'notifications.weekSubmitted', 'url' => '/diaries/7'])
            ->assertJsonFragment(['key' => 'notifications.weekChecked']);

        $this->actingAs($this->student)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.count', 2);
    }

    public function test_unread_filter_and_pagination(): void
    {
        /** @var DatabaseNotification $checked */
        $checked = $this->student->notifications()
            ->whereJsonContains('data', ['key' => 'notifications.weekChecked'])
            ->firstOrFail();
        $checked->forceFill(['read_at' => now()])->save();

        $this->actingAs($this->student)
            ->getJson('/api/v1/notifications?filter=unread')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.unread', 1)
            ->assertJsonPath('data.0.key', 'notifications.weekSubmitted');

        $this->actingAs($this->student)
            ->getJson('/api/v1/notifications?per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_read_is_idempotent_and_foreign_notification_is_not_found(): void
    {
        /** @var DatabaseNotification $notification */
        $notification = $this->student->notifications()->firstOrFail();

        $this->actingAs($this->student)
            ->postJson("/api/v1/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJsonPath('data.id', $notification->id)
            ->assertJsonPath('data.read_at', fn (?string $value): bool => $value !== null);

        $this->actingAs($this->student)
            ->postJson("/api/v1/notifications/{$notification->id}/read")
            ->assertOk();

        $this->assertSame(1, DatabaseNotification::query()->whereNotNull('read_at')->count());

        /** @var DatabaseNotification $foreign */
        $foreign = $this->other->notifications()->firstOrFail();

        $this->actingAs($this->student)
            ->postJson("/api/v1/notifications/{$foreign->id}/read")
            ->assertNotFound();

        $this->assertNull($foreign->refresh()->read_at);
    }

    public function test_read_all_marks_only_own_notifications_and_returns_remaining_unread(): void
    {
        $this->actingAs($this->student)
            ->postJson('/api/v1/notifications/read-all')
            ->assertOk()
            // The count is the remaining unread number, not the rows updated.
            ->assertJsonPath('data.count', 0);

        $this->actingAs($this->student)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.count', 0);

        $this->assertSame(2, DatabaseNotification::query()
            ->where('notifiable_id', $this->student->id)
            ->whereNotNull('read_at')
            ->count());
        $this->assertSame(0, DatabaseNotification::query()
            ->where('notifiable_id', $this->other->id)
            ->whereNotNull('read_at')
            ->count());
    }

    public function test_guest_cannot_read_notifications(): void
    {
        $this->getJson('/api/v1/notifications')->assertUnauthorized();
    }
}
