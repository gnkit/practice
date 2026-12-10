<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Jobs\GenerateReportExport;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Tests\TestCase;

final class QueueTimeoutTest extends TestCase
{
    public function test_database_queue_retry_after_exceeds_the_longest_job_timeout(): void
    {
        $job = new GenerateReportExport(1);

        $this->assertGreaterThan(
            $job->timeout,
            (int) config('queue.connections.database.retry_after'),
            'retry_after must be larger than the longest job timeout, otherwise a second worker re-runs a still-running job.',
        );
    }

    public function test_report_export_dispatch_is_unique_per_export(): void
    {
        $job = new GenerateReportExport(42);

        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame('report-export:42', $job->uniqueId());
        $this->assertGreaterThanOrEqual($job->timeout, $job->uniqueFor);
    }
}
