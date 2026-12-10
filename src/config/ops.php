<?php

declare(strict_types=1);

return [
    /*
     * Orchestrator-facing signals. A missing or stale heartbeat makes the
     * container unhealthy; the health endpoint reports it as advisory so a
     * worker restart never turns readiness off for the whole API.
     */
    'heartbeat_ttl' => (int) env('OPS_HEARTBEAT_TTL', 300),

    /*
     * Compose sets this per container (`worker` / `scheduler`) so the shared
     * `--only=heartbeat` check tests the heartbeat that container owns.
     * Unset locally, where both marks are checked.
     */
    'heartbeat_name' => env('OPS_HEARTBEAT_NAME'),

    /*
     * A queued job older than this means no worker is draining the queue.
     * The database queue is the default; Redis remains optional.
     */
    'queue_backlog_seconds' => (int) env('OPS_QUEUE_BACKLOG_SECONDS', 600),

    'disk_free_percent' => (int) env('OPS_DISK_FREE_PERCENT', 15),
    'disk_warning_percent' => (int) env('OPS_DISK_WARNING_PERCENT', 20),
    'disk_path' => env('OPS_DISK_PATH', base_path()),

    /*
     * Capacity check inputs mirror the FPM pool and MySQL profile configured
     * on the host. The 8 GB profile is a reference; the check is the gate.
     */
    'capacity' => [
        'fpm_max_children' => (int) env('OPS_FPM_MAX_CHILDREN', 16),
        'mysql_buffer_pool_mb' => (int) env('OPS_MYSQL_BUFFER_POOL_MB', 1536),
        'import_memory_mb' => (int) env('OPS_IMPORT_MEMORY_MB', 1024),
        'max_ratio' => (float) env('OPS_CAPACITY_MAX_RATIO', 0.8),
        'meminfo_path' => env('OPS_MEMINFO_PATH', '/proc/meminfo'),
    ],
];
