<?php

declare(strict_types=1);

namespace Tests\Feature\Ops;

use App\Services\Ops\Heartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class HeartbeatTest extends TestCase
{
    use RefreshDatabase;

    public function test_heartbeat_command_marks_the_scheduler(): void
    {
        $this->assertSame(0, Artisan::call('ops:heartbeat'));

        $age = app(Heartbeat::class)->age(Heartbeat::SCHEDULER);

        $this->assertNotNull($age);
        $this->assertLessThanOrEqual(5, $age);
    }

    public function test_worker_loop_marks_the_worker_and_the_queue(): void
    {
        Event::dispatch(new Looping('database', 'exports'));

        $heartbeat = app(Heartbeat::class);

        $this->assertTrue($heartbeat->isFresh(Heartbeat::WORKER));
        $this->assertTrue($heartbeat->isFresh('queue:exports'));
    }

    public function test_missing_heartbeat_is_not_fresh(): void
    {
        $this->assertFalse(app(Heartbeat::class)->isFresh(Heartbeat::WORKER));
        $this->assertNull(app(Heartbeat::class)->age(Heartbeat::WORKER));
    }
}
