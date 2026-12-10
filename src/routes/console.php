<?php

declare(strict_types=1);

use App\Console\Commands\AuditPruneCommand;
use App\Console\Commands\FilesPruneCommand;
use App\Console\Commands\NotifySlaCommand;
use App\Console\Commands\OpsHeartbeatCommand;
use App\Console\Commands\PruneImportBatchesCommand;
use App\Console\Commands\PruneInvitationsCommand;
use App\Console\Commands\PruneNotificationsCommand;
use App\Console\Commands\PruneReportExportsCommand;
use App\Console\Commands\RetryNotificationsCommand;
use App\Services\Sla\SlaService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The scheduler proves it is alive every minute. A stale mark fails
// `ops:check --only=scheduler` and the scheduler container healthcheck.
Schedule::command(OpsHeartbeatCommand::class)
    ->everyMinute()
    ->withoutOverlapping(90)
    ->timezone(SlaService::TIMEZONE);

// SLA reminders use the Asia/Almaty working-day calendar (088). The digest is
// the longest scheduled job, so its overlap lock is the 120 s exception.
Schedule::command(NotifySlaCommand::class)
    ->dailyAt('18:00')
    ->withoutOverlapping(120)
    ->timezone(SlaService::TIMEZONE);

// Notifications that failed after commit are retried from the outbox.
Schedule::command(RetryNotificationsCommand::class)
    ->hourly()
    ->withoutOverlapping(90)
    ->timezone(SlaService::TIMEZONE);

// Notifications are operational data; official records stay in diaries and
// audit_logs. Retention: SLA 15 days, read 90, unread 180, last 100 per user.
Schedule::command(PruneNotificationsCommand::class)
    ->dailyAt('03:30')
    ->withoutOverlapping(90)
    ->timezone(SlaService::TIMEZONE);

// Unfinished import previews carry row-level PII; committed batches keep
// totals only. Abandoned previews and their uploaded files are removed here.
Schedule::command(PruneImportBatchesCommand::class)
    ->dailyAt('03:15')
    ->withoutOverlapping(90)
    ->timezone(SlaService::TIMEZONE);

// Audit records use the interim one-year retention; the command deletes in
// bounded chunks and writes one operational log line, not an audit row.
Schedule::command(AuditPruneCommand::class)
    ->dailyAt('03:00')
    ->withoutOverlapping(90)
    ->timezone(SlaService::TIMEZONE);

// Orphan private files left by a crash or a lost race; rows are the source of
// truth, so only unreferenced files older than the grace period are removed.
Schedule::command(FilesPruneCommand::class)
    ->dailyAt('03:45')
    ->withoutOverlapping(90)
    ->timezone(SlaService::TIMEZONE);

// Report exports are a rebuildable delivery artifact; the row and the xlsx
// leave together after the retention window.
Schedule::command(PruneReportExportsCommand::class)
    ->dailyAt('03:50')
    ->withoutOverlapping(90)
    ->timezone(SlaService::TIMEZONE);

// Only used invitations are retained; the link itself expires earlier.
Schedule::command(PruneInvitationsCommand::class)
    ->dailyAt('03:55')
    ->withoutOverlapping(90)
    ->timezone(SlaService::TIMEZONE);
