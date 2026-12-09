<?php

declare(strict_types=1);

use App\Console\Commands\AuditPruneCommand;
use App\Console\Commands\NotifySlaCommand;
use App\Console\Commands\PruneImportBatchesCommand;
use App\Console\Commands\PruneNotificationsCommand;
use App\Services\Sla\SlaService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// SLA reminders use the Asia/Almaty working-day calendar (088).
Schedule::command(NotifySlaCommand::class)
    ->dailyAt('18:00')
    ->timezone(SlaService::TIMEZONE);

// Notifications are operational data; official records stay in diaries and
// audit_logs. Retention: SLA 15 days, read 90, unread 180, last 100 per user.
Schedule::command(PruneNotificationsCommand::class)
    ->dailyAt('03:30')
    ->timezone(SlaService::TIMEZONE);

// Unfinished import previews carry row-level PII; committed batches keep
// totals only. Abandoned previews and their uploaded files are removed here.
Schedule::command(PruneImportBatchesCommand::class)
    ->dailyAt('03:15')
    ->timezone(SlaService::TIMEZONE);

// Audit records use the interim one-year retention; the command deletes in
// bounded chunks and writes one operational log line, not an audit row.
Schedule::command(AuditPruneCommand::class)
    ->dailyAt('03:00')
    ->timezone(SlaService::TIMEZONE);
