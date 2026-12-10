<?php

declare(strict_types=1);

namespace App\Services\Ops;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Liveness marks written by the scheduler and by every queue worker loop.
 * The cache must stay reachable for the mark to be useful; a cache outage is
 * reported as a missing heartbeat, never as an exception in the worker.
 */
final class Heartbeat
{
    public const SCHEDULER = 'scheduler';

    public const WORKER = 'worker';

    private const PREFIX = 'ops:heartbeat:';

    private const REFRESH_SECONDS = 60;

    public function touch(string $name, ?int $ttl = null): void
    {
        $ttl ??= (int) config('ops.heartbeat_ttl', 300);

        Cache::put(self::PREFIX.$name, now()->getTimestamp(), max(1, $ttl));
    }

    /**
     * Seconds since the last mark, or null when no mark exists or the cache
     * cannot be read.
     */
    public function age(string $name): ?int
    {
        try {
            $value = Cache::get(self::PREFIX.$name);
        } catch (Throwable) {
            return null;
        }

        if (! is_int($value) && ! is_numeric($value)) {
            return null;
        }

        return max(0, now()->getTimestamp() - (int) $value);
    }

    public function isFresh(string $name, ?int $ttl = null): bool
    {
        $ttl ??= (int) config('ops.heartbeat_ttl', 300);
        $age = $this->age($name);

        return $age !== null && $age <= $ttl;
    }

    /**
     * A worker proves that it drains a queue; both the aggregate worker mark
     * and the per-queue mark are kept for operators. The loop event fires
     * every few seconds, so marks are refreshed at most once a minute to keep
     * the database cache cheap.
     */
    public function worker(string $queue): void
    {
        $ttl = (int) config('ops.heartbeat_ttl', 300);

        $this->refresh(self::WORKER, $ttl);
        $this->refresh('queue:'.$queue, $ttl);
    }

    private function refresh(string $name, int $ttl): void
    {
        $age = $this->age($name);

        if ($age !== null && $age < self::REFRESH_SECONDS) {
            return;
        }

        $this->touch($name, $ttl);
    }
}
