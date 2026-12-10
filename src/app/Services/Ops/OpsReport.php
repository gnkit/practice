<?php

declare(strict_types=1);

namespace App\Services\Ops;

use App\Enums\OpsStatus;

final readonly class OpsReport
{
    /**
     * @param  array<string, CheckResult>  $checks
     */
    public function __construct(public array $checks) {}

    public function status(): OpsStatus
    {
        $statuses = array_map(
            static fn (CheckResult $check): OpsStatus => $check->status,
            array_values($this->checks),
        );

        if (in_array(OpsStatus::Error, $statuses, true)) {
            return OpsStatus::Error;
        }

        if (in_array(OpsStatus::Warning, $statuses, true)) {
            return OpsStatus::Warning;
        }

        return OpsStatus::Ok;
    }

    public function exitCode(): int
    {
        return $this->status() === OpsStatus::Ok ? 0 : 1;
    }

    public function check(string $name): ?CheckResult
    {
        return $this->checks[$name] ?? null;
    }

    /**
     * @return array{status: string, checks: array<string, array{name: string, status: string, message: string, value?: float}>, time: string}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status()->value,
            'checks' => array_map(
                static fn (CheckResult $check): array => $check->toArray(),
                $this->checks,
            ),
            'time' => now()->toIso8601String(),
        ];
    }

    public function toPrometheus(): string
    {
        $lines = [
            '# HELP practice_ops_check_status 1 when the named check is not ok.',
            '# TYPE practice_ops_check_status gauge',
        ];

        foreach ($this->checks as $name => $check) {
            $lines[] = sprintf(
                'practice_ops_check_status{check="%s"} %d',
                $name,
                $check->status === OpsStatus::Ok ? 0 : 1,
            );
        }

        $queue = $this->check('queue');

        if ($queue !== null) {
            $lines[] = '# HELP practice_jobs_oldest_seconds Age of the oldest queued job.';
            $lines[] = '# TYPE practice_jobs_oldest_seconds gauge';
            $lines[] = sprintf('practice_jobs_oldest_seconds %s', $this->number($queue->value));
        }

        $failed = $this->check('failed');

        if ($failed !== null) {
            $lines[] = '# HELP practice_failed_jobs_total Jobs currently in failed_jobs.';
            $lines[] = '# TYPE practice_failed_jobs_total gauge';
            $lines[] = sprintf('practice_failed_jobs_total %s', $this->number($failed->value));
        }

        $disk = $this->check('disk');

        if ($disk !== null) {
            $lines[] = '# HELP practice_disk_free_ratio Free space on the application disk.';
            $lines[] = '# TYPE practice_disk_free_ratio gauge';
            $lines[] = sprintf('practice_disk_free_ratio %s', $this->number($disk->value));
        }

        foreach (['scheduler', 'worker'] as $name) {
            $heartbeat = $this->check('heartbeat.'.$name);

            if ($heartbeat === null) {
                continue;
            }

            $lines[] = '# HELP practice_heartbeat_age_seconds Seconds since the last heartbeat.';
            $lines[] = '# TYPE practice_heartbeat_age_seconds gauge';
            $lines[] = sprintf(
                'practice_heartbeat_age_seconds{name="%s"} %s',
                $name,
                $this->number($heartbeat->value),
            );
        }

        return implode("\n", $lines)."\n";
    }

    private function number(?float $value): string
    {
        if ($value === null) {
            return 'NaN';
        }

        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
