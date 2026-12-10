<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class AuditPruneScheduleTest extends TestCase
{
    public function test_audit_prune_is_scheduled_daily_in_almaty(): void
    {
        $this->assertSame(0, Artisan::call('schedule:list', ['--json' => true]));

        /** @var list<array{expression: string, command: string, timezone: string, has_mutex: bool}> $events */
        $events = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $event = collect($events)
            ->first(static fn (array $event): bool => str_contains($event['command'], 'audit:prune'));

        $this->assertNotNull($event, 'audit:prune is not scheduled.');
        $this->assertSame('0 3 * * *', $event['expression']);
        $this->assertSame('Asia/Almaty', $event['timezone']);
    }
}
