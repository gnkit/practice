<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Ops\Heartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_health_endpoint_is_available(): void
    {
        $this->freshHeartbeats();

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('service', 'practice-api')
            ->assertJsonPath('checks.database', true)
            ->assertJsonPath('checks.queue', true)
            ->assertJsonPath('checks.storage', true)
            ->assertJsonPath('checks.scheduler', true)
            ->assertJsonPath('checks.worker', true);
    }

    public function test_missing_heartbeats_only_degrade_readiness(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.database', true)
            ->assertJsonPath('checks.scheduler', false)
            ->assertJsonPath('checks.worker', false);
    }

    public function test_database_outage_returns_503(): void
    {
        config([
            'database.connections.broken' => [
                'driver' => 'mysql',
                'host' => '127.0.0.1',
                'port' => 1,
                'database' => 'missing',
                'username' => 'missing',
                'password' => 'missing',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'prefix_indexes' => true,
                'strict' => true,
                'engine' => null,
            ],
        ]);

        DB::setDefaultConnection('broken');

        try {
            $this->getJson('/api/v1/health')
                ->assertStatus(503)
                ->assertJsonPath('status', 'error')
                ->assertJsonPath('checks.database', false)
                ->assertJsonPath('checks.queue', false);
        } finally {
            DB::setDefaultConnection('mysql');
        }
    }

    private function freshHeartbeats(): void
    {
        $heartbeat = app(Heartbeat::class);
        $heartbeat->touch(Heartbeat::SCHEDULER);
        $heartbeat->touch(Heartbeat::WORKER);
    }
}
