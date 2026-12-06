<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\DiaryWeekStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\SlaSummaryResource;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\Sla\SlaService;
use App\Support\DiaryVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SlaSummaryController extends Controller
{
    public function index(Request $request, SlaService $sla): SlaSummaryResource
    {
        $this->authorize('viewAny', Diary::class);

        /** @var User $user */
        $user = $request->user();

        $summary = Cache::remember(
            sprintf('sla.summary.%d.%s', $user->id, $user->activeRole() ?? ''),
            now()->addSeconds(60),
            function () use ($sla, $user): array {
                // Covers the weekend gap and the one-working-day due_soon
                // threshold; still bounded to the near future.
                $horizon = CarbonImmutable::today()->addDays(8);
                $candidate = $this->candidateWeeks($horizon);

                $query = Diary::query()
                    ->with([
                        'assignment.student',
                        'assignment.tutor',
                        'reviewers.user',
                        'weeks' => $candidate,
                        'weeks.schoolConfirmations',
                    ])
                    ->whereNull('final_grade')
                    ->whereHas('weeks', $candidate);

                DiaryVisibility::apply($query, $user);

                /** @var Collection<int, Diary> $diaries */
                $diaries = $query->get();

                /** @var Collection<int, DiaryWeek> $weeks */
                $weeks = new Collection;

                foreach ($diaries as $diary) {
                    foreach ($diary->weeks as $week) {
                        $week->setRelation('diary', $diary);
                        $weeks->push($week);
                    }
                }

                return $sla->summary($weeks);
            },
        );

        return new SlaSummaryResource($summary);
    }

    /**
     * Only weeks that can still produce due_soon/overdue counters. This keeps
     * the dashboard query bounded by active work instead of all history.
     *
     * The same closure is used by `with()` (receives a relation) and
     * `whereHas()` (receives a query builder), so the parameter is untyped.
     *
     * @return \Closure(mixed): void
     */
    private function candidateWeeks(CarbonImmutable $horizon): \Closure
    {
        return static function ($query) use ($horizon): void {
            $query->where(function (Builder $query) use ($horizon): void {
                $query->where('status', DiaryWeekStatus::Draft->value)
                    ->whereRaw(
                        'GREATEST(ends_on, COALESCE(submission_open_until, ends_on)) <= ?',
                        [$horizon->toDateString()],
                    );
            })->orWhere(function (Builder $query): void {
                $query->where('status', DiaryWeekStatus::Submitted->value)
                    ->whereNotNull('submitted_at');
            })->orWhere(function (Builder $query): void {
                $query->where('status', DiaryWeekStatus::Checked->value)
                    ->whereNotNull('submitted_at')
                    ->whereDoesntHave('schoolConfirmations');
            });
        };
    }
}
