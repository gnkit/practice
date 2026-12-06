<?php

declare(strict_types=1);

namespace App\Services\Dashboard;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\DiaryWeek;
use App\Models\Order;
use App\Models\User;
use App\Services\Diaries\SubmissionWindow;
use App\Services\Sla\SlaService;
use App\Support\DataScope;
use App\Support\Rbac\RoleCatalog;
use App\Support\SchoolRepresentative;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;

/**
 * Read-only role dashboards (089). One card per active role; no dashboard
 * tables and no second SLA calculation layer (088 counters are reused).
 *
 * Relationship cards are still gated by `diaries.view`; the external card is
 * limited to external-reviewer capacity (tutor diaries are excluded). The
 * response is cached for 60 seconds per user + active role, so a role switch
 * reads a different key and never leaks the previous role's scope.
 */
final class DashboardService
{
    private const CACHE_SECONDS = 60;

    public function __construct(private readonly SlaService $sla) {}

    /**
     * @return array{
     *     role: string|null,
     *     family: string,
     *     card: array<string, int|float|string|null>
     * }
     */
    public function for(User $user): array
    {
        $role = $user->activeRole();
        $family = $role === null ? 'staff' : RoleCatalog::family($role);

        /** @var array{
         *     role: string|null,
         *     family: string,
         *     card: array<string, int|float|string|null>
         * } $dashboard
         */
        $dashboard = Cache::remember(
            sprintf('dashboard.%d.%s', $user->id, $role ?? 'none'),
            now()->addSeconds(self::CACHE_SECONDS),
            fn (): array => [
                'role' => $role,
                'family' => $family,
                'card' => $this->card($user, $role, $family),
            ],
        );

        return $dashboard;
    }

    /**
     * @return array<string, int|float|string|null>
     */
    private function card(User $user, ?string $role, string $family): array
    {
        return match ($role) {
            'student' => $this->studentCard($user),
            'teacher' => $this->teacherCard($user),
            'external_reviewer' => $this->externalCard($user),
            'admin' => $this->adminCard(),
            'department_staff', 'department_head', 'dean' => $this->staffCard($user),
            default => $family === 'staff' ? $this->staffCard($user) : [],
        };
    }

    /**
     * @return array<string, int|float|string|null>
     */
    private function studentCard(User $user): array
    {
        if (! $user->can('diaries.view')) {
            return $this->emptyStudentCard();
        }

        /** @var Collection<int, Diary> $diaries */
        $diaries = Diary::query()
            ->with(['weeks'])
            ->whereHas(
                'assignment',
                fn (Builder $assignment): Builder => $assignment->where('student_id', $user->id),
            )
            ->get();

        /** @var Collection<int, DiaryWeek> $weeks */
        $weeks = new Collection;

        foreach ($diaries as $diary) {
            foreach ($diary->weeks as $week) {
                $week->setRelation('diary', $diary);
                $weeks->push($week);
            }
        }

        $checked = $weeks
            ->filter(fn (DiaryWeek $week): bool => $week->status === DiaryWeekStatus::Checked)
            ->count();
        $submitted = $weeks
            ->filter(fn (DiaryWeek $week): bool => $week->status === DiaryWeekStatus::Submitted)
            ->count();
        $draft = $weeks
            ->filter(fn (DiaryWeek $week): bool => $week->status === DiaryWeekStatus::Draft)
            ->count();

        $nextDeadline = null;
        $today = CarbonImmutable::today();

        foreach ($weeks as $week) {
            if ($week->status !== DiaryWeekStatus::Draft) {
                continue;
            }

            $deadline = SubmissionWindow::deadline($week);

            // "Next" means still actionable. An overdue draft is reported by
            // the SLA counters, not as a future-looking deadline.
            if ($deadline->lt($today)) {
                continue;
            }

            if ($nextDeadline === null || $deadline->lt($nextDeadline)) {
                $nextDeadline = $deadline;
            }
        }

        $finalGrade = $diaries
            ->filter(fn (Diary $diary): bool => $diary->final_grade !== null)
            ->sort(
                fn (Diary $a, Diary $b): int => [$b->ends_on->toDateString(), $b->id]
                    <=> [$a->ends_on->toDateString(), $a->id],
            )
            ->first()
            ?->final_grade;

        return [
            'weeks_total' => $weeks->count(),
            'weeks_checked' => $checked,
            'weeks_submitted' => $submitted,
            'weeks_draft' => $draft,
            'progress_percent' => $this->progressPercent($checked, $weeks->count()),
            'next_deadline' => $nextDeadline?->toDateString(),
            'comments' => $weeks
                ->filter(
                    fn (DiaryWeek $week): bool => $week->reviewer_comment !== null
                        && trim($week->reviewer_comment) !== '',
                )
                ->count(),
            'final_grade' => $finalGrade,
            'diaries' => $diaries->count(),
        ];
    }

    /**
     * @return array<string, int|float|string|null>
     */
    private function teacherCard(User $user): array
    {
        if (! $user->can('diaries.view')) {
            return $this->emptyTeacherCard();
        }

        /** @var Collection<int, Diary> $diaries */
        $diaries = Diary::query()
            ->with(['assignment', 'weeks'])
            ->whereHas(
                'assignment',
                fn (Builder $assignment): Builder => $assignment->where('tutor_id', $user->id),
            )
            ->get();

        $weeksToCheck = 0;
        $threshold = CarbonImmutable::today()->subDays(3);

        foreach ($diaries as $diary) {
            foreach ($diary->weeks as $week) {
                if ($week->status === DiaryWeekStatus::Submitted) {
                    $weeksToCheck++;
                }
            }
        }

        $studentsWithoutReports = $diaries
            ->filter(
                fn (Diary $diary): bool => $diary->weeks->contains(
                    fn (DiaryWeek $week): bool => $week->status === DiaryWeekStatus::Draft
                        && $week->report_path === null
                        && $week->ends_on->lt($threshold),
                ),
            )
            ->pluck('assignment.student_id')
            ->unique()
            ->count();

        $average = DiaryReviewer::query()
            ->where('user_id', $user->id)
            ->whereNotNull('grade')
            ->avg('grade');

        return [
            'weeks_to_check' => $weeksToCheck,
            'students_without_reports' => $studentsWithoutReports,
            'average_grade' => $average === null ? null : round((float) $average, 2),
            'diaries' => $diaries->count(),
        ];
    }

    /**
     * @return array<string, int|float|string|null>
     */
    private function staffCard(User $user): array
    {
        $canReadUsers = $user->can('users.view');
        $canReadOrders = $user->can('orders.view') || $user->can('orders.manage');
        $canReadDiaries = $user->can('diaries.view');

        $base = Diary::query();
        DataScope::applyToDiaries($base, $user);

        $students = 0;

        if ($canReadUsers && $canReadDiaries) {
            $students = (int) (clone $base)
                ->join('assignments', 'assignments.id', '=', 'diaries.assignment_id')
                ->distinct()
                ->count('assignments.student_id');
        }

        $orders = 0;

        if ($canReadOrders) {
            // DataScope deliberately lets orders.manage read every order so a
            // manager can pick one. An empty placement still yields a zero
            // dashboard card, as required for scoped roles; only a module
            // view_all keeps global reading without placement.
            if ($user->can('orders.view_all') || DataScope::hasWritePlacement($user)) {
                $orderQuery = Order::query();
                DataScope::applyToOrders($orderQuery, $user);
                $orders = $orderQuery->count();
            }
        }

        $stats = $canReadDiaries
            ? $this->weekStats($base)
            : ['total' => 0, 'checked' => 0, 'overdue' => 0];

        return [
            'students' => $students,
            'orders' => $orders,
            'diaries' => $canReadDiaries ? (clone $base)->count() : 0,
            'overdue_weeks' => $stats['overdue'],
            'weeks_checked' => $stats['checked'],
            'weeks_total' => $stats['total'],
            'progress_percent' => $this->progressPercent($stats['checked'], $stats['total']),
        ];
    }

    /**
     * @return array<string, int|float|string|null>
     */
    private function externalCard(User $user): array
    {
        if (! $user->can('diaries.view')) {
            return $this->emptyExternalCard();
        }

        /** @var Collection<int, Diary> $diaries */
        $diaries = Diary::query()
            ->with(['assignment', 'weeks.schoolConfirmations', 'reviewers.user'])
            ->whereHas(
                'reviewers',
                fn (Builder $reviewer): Builder => $reviewer->where('user_id', $user->id),
            )
            // A tutor also has a reviewer row; the external card is only about
            // the external capacity, so tutored diaries are not counted here.
            ->whereDoesntHave(
                'assignment',
                fn (Builder $assignment): Builder => $assignment->where('tutor_id', $user->id),
            )
            ->get();

        /** @var Collection<int, DiaryWeek> $weeks */
        $weeks = new Collection;

        foreach ($diaries as $diary) {
            foreach ($diary->weeks as $week) {
                $week->setRelation('diary', $diary);
                $weeks->push($week);
            }
        }

        // Only warn about weeks the active external user can actually confirm
        // as an eligible school representative. Resolve eligibility once per
        // diary instead of re-checking every reviewer for every week.
        $eligibleForConfirmation = $diaries
            ->filter(
                fn (Diary $diary): bool => SchoolRepresentative::matches($user, $diary),
            )
            ->pluck('id')
            ->flip();

        $withoutConfirmation = $weeks
            ->filter(
                fn (DiaryWeek $week): bool => $week->diary !== null
                    && $week->diary->final_grade === null
                    && in_array($week->status, [DiaryWeekStatus::Submitted, DiaryWeekStatus::Checked], true)
                    && $week->schoolConfirmations->isEmpty()
                    && $eligibleForConfirmation->has($week->diary_id),
            )
            ->count();

        $withoutGradeDiaries = $diaries
            ->filter(function (Diary $diary) use ($user): bool {
                if ($diary->weeks->isEmpty()
                    || ! $diary->weeks->every(
                        fn (DiaryWeek $week): bool => $week->status === DiaryWeekStatus::Checked,
                    )) {
                    return false;
                }

                $reviewer = $diary->reviewers->firstWhere('user_id', $user->id);

                return $reviewer !== null && $reviewer->grade === null;
            });

        return [
            'students' => $diaries->pluck('assignment.student_id')->unique()->count(),
            'diaries' => $diaries->count(),
            'weeks_without_confirmation' => $withoutConfirmation,
            'weeks_without_grade' => $withoutGradeDiaries
                ->sum(fn (Diary $diary): int => $diary->weeks->count()),
            'diaries_without_grade' => $withoutGradeDiaries->count(),
        ];
    }

    /**
     * @return array<string, int|float|string|null>
     */
    private function adminCard(): array
    {
        return [
            'users' => User::query()->count(),
            'orders' => Order::query()->count(),
            'diaries' => Diary::query()->count(),
            'overdue_weeks' => $this->slaOverdue(Diary::query()),
        ];
    }

    /**
     * @param  Builder<Diary>  $base
     * @return array{total: int, checked: int, overdue: int}
     */
    private function weekStats(Builder $base): array
    {
        /** @var SupportCollection<string, int|string> $counts */
        $counts = DiaryWeek::query()
            ->whereIn('diary_id', (clone $base)->select('diaries.id'))
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $checked = (int) ($counts[DiaryWeekStatus::Checked->value] ?? 0);
        $total = 0;

        foreach ($counts as $count) {
            $total += (int) $count;
        }

        return [
            'total' => $total,
            'checked' => $checked,
            'overdue' => $this->slaOverdue($base),
        ];
    }

    /**
     * The staff/admin card shows overdue student weeks, the same responsibility
     * used by the performance report. School/PPS deadlines stay in
     * `/sla/summary` and are not mixed into this single counter.
     *
     * @param  Builder<Diary>  $base
     */
    private function slaOverdue(Builder $base): int
    {
        $horizon = CarbonImmutable::today()->addDays(8);
        $candidate = $this->sla->candidateWeeks($horizon);

        /** @var Collection<int, Diary> $diaries */
        $diaries = (clone $base)
            ->with([
                'assignment.student',
                'assignment.tutor',
                'reviewers.user',
                'weeks' => $candidate,
                'weeks.schoolConfirmations',
            ])
            ->whereNull('final_grade')
            ->whereHas('weeks', $candidate)
            ->get();

        /** @var Collection<int, DiaryWeek> $weeks */
        $weeks = new Collection;

        foreach ($diaries as $diary) {
            foreach ($diary->weeks as $week) {
                $week->setRelation('diary', $diary);
                $weeks->push($week);
            }
        }

        return $this->sla->summary($weeks)['student']['overdue'];
    }

    /**
     * Stable zero card for a relationship role whose active role has lost the
     * diary read permission. The shape must match the normal card so API
     * consumers do not branch on a permission-dependent schema.
     *
     * @return array<string, int|float|string|null>
     */
    private function emptyStudentCard(): array
    {
        return [
            'weeks_total' => 0,
            'weeks_checked' => 0,
            'weeks_submitted' => 0,
            'weeks_draft' => 0,
            'progress_percent' => 0,
            'next_deadline' => null,
            'comments' => 0,
            'final_grade' => null,
            'diaries' => 0,
        ];
    }

    /**
     * @return array<string, int|float|string|null>
     */
    private function emptyTeacherCard(): array
    {
        return [
            'weeks_to_check' => 0,
            'students_without_reports' => 0,
            'average_grade' => null,
            'diaries' => 0,
        ];
    }

    /**
     * @return array<string, int|float|string|null>
     */
    private function emptyExternalCard(): array
    {
        return [
            'students' => 0,
            'diaries' => 0,
            'weeks_without_confirmation' => 0,
            'weeks_without_grade' => 0,
            'diaries_without_grade' => 0,
        ];
    }

    private function progressPercent(int $checked, int $total): int
    {
        return $total === 0 ? 0 : (int) round(100 * $checked / $total);
    }
}
