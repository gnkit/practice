<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\Notifications\PracticeNotificationService;
use App\Services\Sla\SlaService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

final class NotifySlaCommand extends Command
{
    /** @var string */
    protected $signature = 'notifications:sla';

    /** @var string */
    protected $description = 'Create one daily in-app SLA digest per responsible user';

    public function handle(SlaService $sla, PracticeNotificationService $notifications): int
    {
        $now = $sla->now();
        /** @var array<int, array{user: User, counts: array{student: int, school: int, pps: int}}> $digests */
        $digests = [];
        $weeks = 0;

        DiaryWeek::query()
            ->where($sla->candidateWeeks($now))
            ->whereHas('diary', static fn ($query) => $query->whereNull('final_grade'))
            ->with([
                'diary.assignment.student',
                'diary.assignment.tutor',
                'diary.reviewers.user',
                'confirmations',
            ])
            ->chunkById(500, function (Collection $chunk) use ($sla, $now, &$digests, &$weeks): void {
                foreach ($chunk as $week) {
                    $actionable = false;

                    foreach ($sla->statuses($week, $now) as $responsibility => $status) {
                        if ($status !== SlaService::DUE_SOON && $status !== SlaService::OVERDUE) {
                            continue;
                        }

                        if (! $this->isActionable($week, $responsibility)) {
                            continue;
                        }

                        $actionable = true;

                        foreach ($sla->responsibleUsers($week, $responsibility) as $recipient) {
                            $digests[$recipient->id] ??= [
                                'user' => $recipient,
                                'counts' => ['student' => 0, 'school' => 0, 'pps' => 0],
                            ];
                            $digests[$recipient->id]['counts'][$responsibility]++;
                        }
                    }

                    if ($actionable) {
                        $weeks++;
                    }
                }
            });

        $created = 0;

        foreach ($digests as $digest) {
            if ($notifications->slaDigest($digest['user'], $digest['counts'], $now)) {
                $created++;
            }
        }

        $this->info(sprintf(
            'SLA digests: users=%d, created=%d, weeks=%d',
            count($digests),
            $created,
            $weeks,
        ));

        return self::SUCCESS;
    }

    /**
     * A student is responsible only while their week is a draft. The organization
     * stays responsible after check until it confirms (a checked week may
     * still be confirmed), while PPS is done once the week is checked.
     */
    private function isActionable(DiaryWeek $week, string $responsibility): bool
    {
        if ($responsibility === 'student') {
            return $week->status === DiaryWeekStatus::Draft;
        }

        if ($responsibility === 'school') {
            return $week->submitted_at !== null
                && in_array($week->status, [DiaryWeekStatus::Submitted, DiaryWeekStatus::Checked], true);
        }

        return $week->status === DiaryWeekStatus::Submitted && $week->submitted_at !== null;
    }
}
