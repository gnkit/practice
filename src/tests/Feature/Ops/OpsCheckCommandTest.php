<?php

declare(strict_types=1);

namespace Tests\Feature\Ops;

use App\Services\Ops\Heartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OpsCheckCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_heartbeat_check_passes_when_both_marks_are_fresh(): void
    {
        $heartbeat = app(Heartbeat::class);
        $heartbeat->touch(Heartbeat::SCHEDULER);
        $heartbeat->touch(Heartbeat::WORKER);

        $this->assertSame(0, Artisan::call('ops:check', ['--only' => 'heartbeat']));
    }

    public function test_heartbeat_check_fails_when_a_mark_is_missing(): void
    {
        $this->assertSame(1, Artisan::call('ops:check', ['--only' => 'heartbeat']));
        $this->assertStringContainsString('heartbeat_missing', Artisan::output());
    }

    public function test_heartbeat_check_can_be_scoped_to_one_container(): void
    {
        $heartbeat = app(Heartbeat::class);
        $heartbeat->touch(Heartbeat::SCHEDULER);
        config(['ops.heartbeat_name' => Heartbeat::WORKER]);

        // The scheduler mark does not satisfy a worker container.
        $this->assertSame(1, Artisan::call('ops:check', ['--only' => 'heartbeat']));

        $heartbeat->touch(Heartbeat::WORKER);
        $this->assertSame(0, Artisan::call('ops:check', ['--only' => 'heartbeat']));
    }

    public function test_queue_backlog_fails_the_check(): void
    {
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->subMinutes(15)->getTimestamp(),
            'created_at' => now()->subMinutes(15)->getTimestamp(),
        ]);

        $this->assertSame(1, Artisan::call('ops:check', ['--only' => 'queue', '--json' => true]));

        /** @var array{status: string, checks: array<string, array{message: string, value: float}>} $report */
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('error', $report['status']);
        $this->assertSame('queue_backlog', $report['checks']['queue']['message']);
        $this->assertGreaterThan(600, $report['checks']['queue']['value']);
    }

    public function test_failed_jobs_fail_the_check(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'test',
            'failed_at' => now(),
        ]);

        $this->assertSame(1, Artisan::call('ops:check', ['--only' => 'failed']));
    }

    public function test_unknown_check_returns_two(): void
    {
        $this->assertSame(2, Artisan::call('ops:check', ['--only' => 'nope']));
        $this->assertStringContainsString('Unknown ops check: nope', Artisan::output());
    }

    public function test_prometheus_output_contains_the_expected_metrics(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'test',
            'failed_at' => now(),
        ]);

        $this->assertSame(1, Artisan::call('ops:check', [
            '--only' => 'queue,failed',
            '--prometheus' => true,
        ]));

        $output = Artisan::output();

        $this->assertStringContainsString('practice_jobs_oldest_seconds 0', $output);
        $this->assertStringContainsString('practice_failed_jobs_total 1', $output);
    }

    public function test_capacity_fails_in_production_when_the_profile_exceeds_80_percent(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'meminfo');
        file_put_contents($path, "MemTotal:        1048576 kB\n");

        config([
            'ops.capacity.meminfo_path' => $path,
            'ops.capacity.fpm_max_children' => 16,
            'ops.capacity.mysql_buffer_pool_mb' => 1536,
            'ops.capacity.import_memory_mb' => 1024,
        ]);

        $this->app->detectEnvironment(static fn (): string => 'production');

        try {
            $this->assertSame(1, Artisan::call('ops:check', ['--only' => 'capacity']));
            $this->assertStringContainsString('capacity 540', Artisan::output());
        } finally {
            @unlink($path);
            $this->app->detectEnvironment(static fn (): string => 'testing');
        }
    }

    public function test_capacity_passes_when_the_profile_fits(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'meminfo');
        file_put_contents($path, "MemTotal:       16777216 kB\n");

        config([
            'ops.capacity.meminfo_path' => $path,
            'ops.capacity.fpm_max_children' => 16,
            'ops.capacity.mysql_buffer_pool_mb' => 1536,
            'ops.capacity.import_memory_mb' => 1024,
        ]);

        $this->app->detectEnvironment(static fn (): string => 'production');

        try {
            $this->assertSame(0, Artisan::call('ops:check', ['--only' => 'capacity']));
        } finally {
            @unlink($path);
            $this->app->detectEnvironment(static fn (): string => 'testing');
        }
    }

    public function test_dev_dependencies_fail_only_in_production(): void
    {
        $this->assertSame(0, Artisan::call('ops:check', ['--only' => 'dependencies']));

        $this->app->detectEnvironment(static fn (): string => 'production');

        try {
            $this->assertSame(1, Artisan::call('ops:check', ['--only' => 'dependencies']));
            $this->assertStringContainsString('dev_dependencies_present', Artisan::output());
        } finally {
            $this->app->detectEnvironment(static fn (): string => 'testing');
        }
    }
}
