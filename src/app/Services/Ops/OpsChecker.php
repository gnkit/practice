<?php

declare(strict_types=1);

namespace App\Services\Ops;

use App\Enums\OpsStatus;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/**
 * One implementation behind `ops:check`, the health endpoint and the Compose
 * healthchecks. Checks return stable message codes, never exception text:
 * operators get the class of failure, logs keep the details.
 */
final class OpsChecker
{
    /**
     * Internal check name => names accepted by `--only`.
     *
     * @var array<string, list<string>>
     */
    private const GROUPS = [
        'db' => ['db'],
        'queue' => ['queue'],
        'failed' => ['failed'],
        'disk' => ['disk'],
        'storage' => ['storage'],
        'heartbeat.scheduler' => ['heartbeat', 'scheduler'],
        'heartbeat.worker' => ['heartbeat', 'worker'],
        'dependencies' => ['dependencies'],
        'php' => ['php'],
        'capacity' => ['capacity'],
    ];

    public function __construct(
        private readonly Heartbeat $heartbeat,
        private readonly CapacityCheck $capacity,
        private readonly PhpConfigGuard $php,
    ) {}

    /**
     * @param  list<string>  $only
     */
    public function run(array $only = []): OpsReport
    {
        $names = $this->selected($only);
        $results = [];

        foreach ($names as $name) {
            $results[$name] = match ($name) {
                'db' => $this->database(),
                'queue' => $this->queue(),
                'failed' => $this->failedJobs(),
                'disk' => $this->disk(),
                'storage' => $this->storage(),
                'heartbeat.scheduler' => $this->heartbeat(Heartbeat::SCHEDULER),
                'heartbeat.worker' => $this->heartbeat(Heartbeat::WORKER),
                'dependencies' => $this->dependencies(),
                'php' => $this->phpConfig(),
                'capacity' => $this->capacity(),
                default => throw new InvalidArgumentException('Unknown ops check: '.$name),
            };
        }

        return new OpsReport($results);
    }

    /**
     * @param  list<string>  $only
     * @return list<string>
     */
    private function selected(array $only): array
    {
        if ($only === []) {
            return array_keys(self::GROUPS);
        }

        $selected = [];

        foreach ($only as $requested) {
            $matched = false;

            // A Compose container owns exactly one heartbeat; ask it about
            // that one even though the CLI keeps the aggregate alias.
            if ($requested === 'heartbeat') {
                $owned = (string) config('ops.heartbeat_name', '');

                if (in_array($owned, [Heartbeat::SCHEDULER, Heartbeat::WORKER], true)) {
                    $selected['heartbeat.'.$owned] = true;

                    continue;
                }
            }

            foreach (self::GROUPS as $internal => $aliases) {
                if (! in_array($requested, $aliases, true)) {
                    continue;
                }

                $matched = true;
                $selected[$internal] = true;
            }

            if (! $matched) {
                throw new InvalidArgumentException('Unknown ops check: '.$requested);
            }
        }

        return array_keys($selected);
    }

    private function database(): CheckResult
    {
        try {
            DB::select('select 1');
        } catch (Throwable) {
            return $this->error('db', 'database_unavailable');
        }

        return $this->ok('db', 'database_ok');
    }

    private function queue(): CheckResult
    {
        try {
            $oldest = DB::table('jobs')->min('available_at');
        } catch (Throwable) {
            return $this->error('queue', 'queue_unavailable');
        }

        if ($oldest === null) {
            return $this->ok('queue', 'queue_empty', 0);
        }

        $age = max(0, now()->getTimestamp() - (int) $oldest);
        $limit = (int) config('ops.queue_backlog_seconds', 600);

        if ($age > $limit) {
            return $this->error('queue', 'queue_backlog', (float) $age);
        }

        return $this->ok('queue', 'queue_ok', (float) $age);
    }

    private function failedJobs(): CheckResult
    {
        try {
            $count = DB::table('failed_jobs')->count();
        } catch (Throwable) {
            return $this->error('failed', 'failed_jobs_unavailable');
        }

        if ($count > 0) {
            return $this->error('failed', 'failed_jobs_present', (float) $count);
        }

        return $this->ok('failed', 'failed_jobs_empty', 0);
    }

    private function disk(): CheckResult
    {
        $path = (string) config('ops.disk_path', base_path());
        $free = @disk_free_space($path);
        $total = @disk_total_space($path);

        if ($free === false || $total === false || $total <= 0) {
            return $this->error('disk', 'disk_unavailable');
        }

        $ratio = $free / $total;
        $failBelow = (int) config('ops.disk_free_percent', 15) / 100;
        $warnBelow = (int) config('ops.disk_warning_percent', 20) / 100;

        if ($ratio < $failBelow) {
            return $this->error('disk', 'disk_low', $ratio);
        }

        if ($ratio < $warnBelow) {
            return new CheckResult('disk', OpsStatus::Warning, 'disk_low', $ratio);
        }

        return $this->ok('disk', 'disk_ok', $ratio);
    }

    private function storage(): CheckResult
    {
        foreach ([storage_path('app/private'), storage_path('framework')] as $path) {
            if (! is_dir($path) || ! is_writable($path)) {
                return $this->error('storage', 'storage_unwritable');
            }
        }

        return $this->ok('storage', 'storage_ok');
    }

    private function heartbeat(string $name): CheckResult
    {
        $ttl = (int) config('ops.heartbeat_ttl', 300);
        $age = $this->heartbeat->age($name);

        if ($age === null) {
            return $this->error('heartbeat.'.$name, 'heartbeat_missing');
        }

        if ($age > $ttl) {
            return $this->error('heartbeat.'.$name, 'heartbeat_stale', (float) $age);
        }

        return $this->ok('heartbeat.'.$name, 'heartbeat_ok', (float) $age);
    }

    private function dependencies(): CheckResult
    {
        if (! app()->environment('production')) {
            return $this->ok('dependencies', 'dependencies_not_applicable');
        }

        $devPackages = [
            'pestphp' => base_path('vendor/pestphp'),
            'phpstan' => base_path('vendor/phpstan'),
            'phpunit' => base_path('vendor/phpunit'),
            'pint' => base_path('vendor/laravel/pint'),
        ];

        $present = array_keys(array_filter($devPackages, static fn (string $path): bool => is_dir($path)));

        if ($present !== []) {
            return $this->error('dependencies', 'dev_dependencies_present:'.implode(',', $present));
        }

        return $this->ok('dependencies', 'dependencies_ok');
    }

    private function phpConfig(): CheckResult
    {
        $violations = $this->php->violations();

        if ($violations === []) {
            return $this->ok('php', 'php_config_ok');
        }

        if (app()->environment('production')) {
            return $this->error('php', 'php_config_invalid:'.implode(',', $violations));
        }

        return new CheckResult('php', OpsStatus::Warning, 'php_config_invalid:'.implode(',', $violations));
    }

    private function capacity(): CheckResult
    {
        try {
            $result = $this->capacity->evaluate();
        } catch (Throwable) {
            return $this->error('capacity', 'capacity_unavailable');
        }

        $message = sprintf(
            'capacity %.1f%% (peak %.0f MB of %.0f MB)',
            $result['ratio'] * 100,
            $result['peak_mb'],
            $result['total_mb'],
        );

        if ($result['ratio'] > $result['max_ratio']) {
            $status = app()->environment('production') ? OpsStatus::Error : OpsStatus::Warning;

            return new CheckResult('capacity', $status, $message, $result['ratio']);
        }

        return $this->ok('capacity', $message, $result['ratio']);
    }

    private function ok(string $name, string $message, ?float $value = null): CheckResult
    {
        return new CheckResult($name, OpsStatus::Ok, $message, $value);
    }

    private function error(string $name, string $message, ?float $value = null): CheckResult
    {
        return new CheckResult($name, OpsStatus::Error, $message, $value);
    }
}
