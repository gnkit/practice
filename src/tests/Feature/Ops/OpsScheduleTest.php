<?php

declare(strict_types=1);

namespace Tests\Feature\Ops;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class OpsScheduleTest extends TestCase
{
    public function test_heartbeat_and_retention_commands_are_scheduled_without_overlap(): void
    {
        $this->artisan('schedule:list');

        /** @var list<Event> $events */
        $events = app(Schedule::class)->events();

        $expected = [
            'ops:heartbeat' => ['* * * * *', 90],
            'reports:prune' => ['50 3 * * *', 90],
            'invitations:prune' => ['55 3 * * *', 90],
            'notifications:sla' => ['0 18 * * *', 120],
        ];

        foreach ($expected as $command => [$expression, $expiresAt]) {
            $event = collect($events)->first(
                static fn (Event $event): bool => str_contains((string) $event->command, $command),
            );

            $this->assertInstanceOf(Event::class, $event, $command.' is not scheduled.');
            $this->assertSame($expression, $event->expression);
            $this->assertTrue($event->withoutOverlapping, $command.' must not overlap.');
            $this->assertSame($expiresAt, $event->expiresAt, $command.' mutex TTL');
            $this->assertSame('Asia/Almaty', $event->timezone);
        }
    }
}
