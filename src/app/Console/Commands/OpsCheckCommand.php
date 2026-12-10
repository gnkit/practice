<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Ops\CheckResult;
use App\Services\Ops\OpsChecker;
use App\Services\Ops\OpsReport;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

final class OpsCheckCommand extends Command
{
    /** @var string */
    protected $signature = 'ops:check
        {--json : Print a machine-readable report}
        {--prometheus : Print Prometheus metrics}
        {--only= : Comma-separated checks (db,queue,failed,disk,storage,heartbeat,scheduler,worker,dependencies,php,capacity)}';

    /** @var string */
    protected $description = 'Check the production readiness signals used by healthchecks and alerting';

    public function handle(OpsChecker $checker): int
    {
        if ((bool) $this->option('json') && (bool) $this->option('prometheus')) {
            $this->error('Choose either --json or --prometheus.');

            return 2;
        }

        $only = $this->selectedChecks();

        try {
            $report = $checker->run($only);
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return 2;
        } catch (Throwable $exception) {
            // Unknown failure: do not leak connection strings or SQL into the
            // healthcheck output. The class is enough to start an investigation.
            $this->error('ops check failed: '.$exception::class);

            return 2;
        }

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } elseif ((bool) $this->option('prometheus')) {
            $this->output->write($report->toPrometheus());
        } else {
            $this->renderTable($report);
        }

        return $report->exitCode();
    }

    /**
     * @return list<string>
     */
    private function selectedChecks(): array
    {
        $raw = trim((string) $this->option('only'));

        if ($raw === '') {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn (string $name): string => trim($name), explode(',', $raw)),
            static fn (string $name): bool => $name !== '',
        ));
    }

    private function renderTable(OpsReport $report): void
    {
        $rows = array_map(
            static fn (CheckResult $check): array => [
                $check->name,
                $check->status->value,
                $check->message,
            ],
            array_values($report->checks),
        );

        $this->table(['check', 'status', 'message'], $rows);
        $this->line('overall: '.$report->status()->value);
    }
}
