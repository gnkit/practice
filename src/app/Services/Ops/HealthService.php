<?php

declare(strict_types=1);

namespace App\Services\Ops;

use App\Enums\OpsStatus;

/**
 * Readiness contract for the orchestrator:
 * critical checks drive the status code, advisory checks only mark degraded.
 * A dead scheduler must not remove a healthy API from the load balancer.
 */
final class HealthService
{
    /** @var array<string, string> internal check => response key */
    private const CRITICAL = ['db' => 'database', 'queue' => 'queue', 'storage' => 'storage'];

    /** @var list<string> */
    private const ADVISORY = ['heartbeat.scheduler', 'heartbeat.worker'];

    public function __construct(private readonly OpsChecker $checker) {}

    /**
     * @return array{status: string, checks: array<string, bool>}
     */
    public function check(): array
    {
        $report = $this->checker->run(['db', 'queue', 'storage', 'heartbeat']);
        $checks = [];
        $criticalOk = true;
        $advisoryOk = true;

        foreach (self::CRITICAL as $name => $key) {
            $ok = $this->isOk($report->check($name));
            $checks[$key] = $ok;
            $criticalOk = $criticalOk && $ok;
        }

        foreach (self::ADVISORY as $name) {
            $ok = $this->isOk($report->check($name));
            $checks[$this->shortName($name)] = $ok;
            $advisoryOk = $advisoryOk && $ok;
        }

        $status = match (true) {
            ! $criticalOk => 'error',
            ! $advisoryOk => 'degraded',
            default => 'ok',
        };

        return ['status' => $status, 'checks' => $checks];
    }

    private function isOk(?CheckResult $result): bool
    {
        return $result !== null && $result->status === OpsStatus::Ok;
    }

    private function shortName(string $name): string
    {
        return str_starts_with($name, 'heartbeat.') ? substr($name, 10) : $name;
    }
}
