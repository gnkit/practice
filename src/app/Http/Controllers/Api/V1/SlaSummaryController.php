<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\SlaSummaryResource;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\Sla\SlaService;
use App\Support\DiaryVisibility;
use Carbon\CarbonImmutable;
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
                $candidate = $sla->candidateWeeks($horizon);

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
}
