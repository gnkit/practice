<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\DiaryWeekStatus;
use App\Exceptions\DiaryAccessException;
use App\Exceptions\SubmissionWindowException;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\DataScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DiaryWeekService
{
    /** @var list<string> */
    private const ALLOWED_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip',
    ];

    /** Bulk skip reason: the diary has no closed draft week to open (093). */
    private const SKIP_NO_CLOSED_DRAFT_WEEKS = 'no_closed_draft_weeks';

    /**
     * Canonical placement chain, eager-loaded so DataScope/UserPlacement do
     * not query per diary.
     *
     * @var list<string>
     */
    private const PLACEMENT_RELATIONS = [
        'assignment.student.group.program.department.faculty',
        'assignment.student.program.department.faculty',
        'assignment.student.department.faculty',
        'assignment.student.faculty',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    public function uploadReport(DiaryWeek $week, UploadedFile $file, User $actor): DiaryWeek
    {
        $old = $week->report_path;

        // Keep the old file until the new one is stored and the row is updated.
        $path = $this->store($week, $file, 'report');

        $week->update(['report_path' => $path]);

        if ($old !== null && $old !== $path) {
            Storage::disk('local')->delete($old);
        }

        $this->audit->log(
            $actor,
            $old === null ? 'week.report_uploaded' : 'week.report_replaced',
            $week,
            $old === null ? [] : ['report_path' => $old],
            ['report_path' => $path],
        );

        return $week->refresh()->load('diary');
    }

    public function deleteReport(DiaryWeek $week, User $actor): DiaryWeek
    {
        if ($week->report_path !== null) {
            $this->audit->log($actor, 'week.report_deleted', $week, [
                'report_path' => $week->report_path,
            ]);

            Storage::disk('local')->delete($week->report_path);

            $week->update(['report_path' => null]);
        }

        return $week->refresh()->load('diary');
    }

    public function uploadExplanation(DiaryWeek $week, UploadedFile $file, User $actor): DiaryWeek
    {
        $old = $week->explanation_path;

        // Keep the old file until the new one is stored and the row is updated.
        $path = $this->store($week, $file, 'explanation');

        $week->update(['explanation_path' => $path]);

        if ($old !== null && $old !== $path) {
            Storage::disk('local')->delete($old);
        }

        $this->audit->log(
            $actor,
            $old === null ? 'week.explanation_uploaded' : 'week.explanation_replaced',
            $week,
            $old === null ? [] : ['explanation_path' => $old],
            ['explanation_path' => $path],
        );

        return $week->refresh()->load('diary');
    }

    public function deleteExplanation(DiaryWeek $week, User $actor): DiaryWeek
    {
        if ($week->explanation_path !== null) {
            $this->audit->log($actor, 'week.explanation_deleted', $week, [
                'explanation_path' => $week->explanation_path,
            ]);

            Storage::disk('local')->delete($week->explanation_path);

            $week->update(['explanation_path' => null]);
        }

        return $week->refresh()->load('diary');
    }

    public function check(DiaryWeek $week, ?string $comment, User $actor): DiaryWeek
    {
        if ($week->status !== DiaryWeekStatus::Submitted) {
            throw ValidationException::withMessages([
                'week' => __('messages.weeks.check_draft_only'),
            ]);
        }

        $week->update([
            'status' => DiaryWeekStatus::Checked->value,
            'reviewer_comment' => $comment,
        ]);

        $this->audit->log($actor, 'week.checked', $week, [], [
            'number' => $week->number,
            'reviewer_comment' => $comment,
        ]);

        return $week->refresh()->load('diary');
    }

    public function returnWeek(
        DiaryWeek $week,
        string $comment,
        CarbonImmutable $until,
        User $actor,
    ): DiaryWeek {
        if (! in_array($week->status, [DiaryWeekStatus::Submitted, DiaryWeekStatus::Checked], true)) {
            throw ValidationException::withMessages([
                'week' => __('messages.weeks.return_state'),
            ]);
        }

        $wasChecked = $week->status === DiaryWeekStatus::Checked;

        $week->update([
            'status' => DiaryWeekStatus::Draft->value,
            'reviewer_comment' => $comment,
            'submission_open_until' => $until->toDateString(),
        ]);

        $this->audit->log($actor, $wasChecked ? 'week.reopened' : 'week.returned', $week, [], [
            'number' => $week->number,
            'reviewer_comment' => $comment,
            'submission_open_until' => $until->toDateString(),
        ]);

        return $week->refresh()->load('diary');
    }

    public function submit(DiaryWeek $week, User $actor): DiaryWeek
    {
        if ($week->status !== DiaryWeekStatus::Draft) {
            throw ValidationException::withMessages([
                'week' => __('messages.weeks.already_submitted'),
            ]);
        }

        if ($week->report_path === null) {
            throw ValidationException::withMessages([
                'report' => __('messages.weeks.report_required'),
            ]);
        }

        $week->update([
            'status' => DiaryWeekStatus::Submitted->value,
        ]);

        $this->audit->log($actor, 'week.submitted', $week, [], [
            'number' => $week->number,
        ]);

        return $week->refresh()->load('diary');
    }

    /**
     * Opens (or extends) the submission window of a single week. The reason
     * is mandatory (ТЗ v4 §10.1) and lands in the audit trail together with
     * the update in one transaction.
     */
    public function openSubmission(
        DiaryWeek $week,
        CarbonImmutable $until,
        string $reason,
        User $actor,
    ): DiaryWeek {
        return DB::transaction(function () use ($week, $until, $reason, $actor): DiaryWeek {
            // Stable lock order everywhere: diary first, then its week.
            $diary = Diary::query()
                ->whereKey($week->diary_id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var DiaryWeek $locked */
            $locked = DiaryWeek::query()
                ->whereKey($week->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->setRelation('diary', $diary);

            $this->assertOpenable($locked);
            $this->assertNotShrinking($locked, $until);
            $this->openSubmissionWindow($locked, $until, $reason, $actor, 'single');

            $refreshed = $locked->refresh();
            $refreshed->setRelation('diary', $diary);

            return $refreshed;
        });
    }

    /**
     * Opens every closed, never-extended draft week of the selected diaries
     * until a common deadline. Authorization is all-or-nothing: one
     * out-of-scope diary rejects the whole request before anything is written;
     * eligibility is re-checked on locked rows and merely reported as skipped.
     *
     * @param  list<int>  $diaryIds
     * @return array{opened: int, weeks: list<DiaryWeek>, skipped: list<array{diary_id: int, reason: string}>}
     */
    public function openSubmissionForDiaries(
        array $diaryIds,
        CarbonImmutable $until,
        string $reason,
        User $actor,
    ): array {
        $ids = array_values(array_unique($diaryIds));
        sort($ids);

        // Authorise every diary before taking any lock: one foreign or
        // missing id must not lock other tenants' rows. Missing and foreign
        // ids share one response so ids cannot be enumerated.
        $visible = Diary::query()
            ->with(self::PLACEMENT_RELATIONS)
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        foreach ($ids as $diaryId) {
            $diary = $visible->get($diaryId);

            if ($diary === null || ! DataScope::canManageDiary($actor, $diary)) {
                throw new DiaryAccessException(
                    'diary_not_available',
                    __('messages.diaries.not_visible'),
                );
            }
        }

        [$weeks, $skipped] = DB::transaction(function () use ($ids, $until, $reason, $actor): array {
            // Stable lock order (id ascending) for overlapping batches:
            // diaries first, then only the candidate weeks. Locking just the
            // draft/never-extended rows keeps submit/check/return of other
            // weeks unblocked and serialises with publish/date edits via the
            // diary lock.
            Diary::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            DiaryWeek::query()
                ->whereIn('diary_id', $ids)
                ->where('status', DiaryWeekStatus::Draft->value)
                ->whereNull('submission_open_until')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $diaries = Diary::query()
                ->with([
                    ...self::PLACEMENT_RELATIONS,
                    'reviewers',
                    'weeks.schoolConfirmations.user',
                ])
                ->whereIn('id', $ids)
                ->get()
                ->keyBy('id');

            /** @var list<DiaryWeek> $weeks */
            $weeks = [];
            /** @var list<array{diary_id: int, reason: string}> $skipped */
            $skipped = [];

            foreach ($ids as $diaryId) {
                /** @var Diary $diary */
                $diary = $diaries->get($diaryId);

                $eligible = $diary->weeks
                    ->filter(fn (DiaryWeek $week): bool => $diary->final_grade === null
                        && $this->isBulkEligible($week))
                    ->values();

                if ($eligible->isEmpty()) {
                    $skipped[] = [
                        'diary_id' => (int) $diaryId,
                        'reason' => self::SKIP_NO_CLOSED_DRAFT_WEEKS,
                    ];

                    continue;
                }

                foreach ($eligible as $week) {
                    // Keep the already loaded diary on the week so the
                    // resource policy checks need no extra queries.
                    $week->setRelation('diary', $diary);

                    $this->openSubmissionWindow($week, $until, $reason, $actor, 'bulk');

                    $weeks[] = $week;
                }
            }

            if ($weeks === []) {
                throw new SubmissionWindowException(
                    'no_eligible_weeks',
                    __('messages.diaries.no_eligible_weeks'),
                );
            }

            return [$weeks, $skipped];
        });

        return [
            'opened' => count($weeks),
            'weeks' => $weeks,
            'skipped' => $skipped,
        ];
    }

    public function closeSubmission(DiaryWeek $week, User $actor): DiaryWeek
    {
        return DB::transaction(function () use ($week, $actor): DiaryWeek {
            // Same diary → week lock order as open/bulk, so a concurrent
            // group extension and an explicit close serialise correctly.
            Diary::query()->whereKey($week->diary_id)->lockForUpdate()->firstOrFail();

            /** @var DiaryWeek $locked */
            $locked = DiaryWeek::query()
                ->whereKey($week->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $before = ['submission_open_until' => $locked->submission_open_until?->toDateString()];

            $locked->update(['submission_open_until' => null]);

            $this->audit->log($actor, 'week.submission_closed', $locked, $before);

            return $locked->refresh()->load('diary');
        });
    }

    public function updateComment(DiaryWeek $week, ?string $comment, User $actor): DiaryWeek
    {
        $before = ['student_comment' => $week->student_comment];

        $week->update(['student_comment' => $comment]);

        $this->audit->log($actor, 'week.comment_updated', $week, $before, [
            'student_comment' => $comment,
        ]);

        return $week->refresh()->load('diary');
    }

    /**
     * Re-checks the openable state on the locked row: the policy already did
     * this before the request reached the service, but another request may
     * have changed the week in between.
     */
    private function assertOpenable(DiaryWeek $week): void
    {
        if ($week->diary?->final_grade !== null
            || $week->status !== DiaryWeekStatus::Draft
            || ! SubmissionWindow::canBeOpened($week)) {
            throw new SubmissionWindowException(
                'window_state_changed',
                __('messages.diaries.window_state_changed'),
            );
        }
    }

    /**
     * Extension may not move an active deadline backwards; shortening an
     * active window is done explicitly through close + open.
     */
    private function assertNotShrinking(DiaryWeek $week, CarbonImmutable $until): void
    {
        $current = $week->submission_open_until;

        if ($current !== null && $current->gt($until)) {
            throw new SubmissionWindowException(
                'until_before_current',
                __('messages.diaries.until_before_current'),
            );
        }
    }

    /**
     * The shared write+audit path for both the single and the bulk extension.
     */
    private function openSubmissionWindow(
        DiaryWeek $week,
        CarbonImmutable $until,
        string $reason,
        User $actor,
        string $source,
    ): void {
        $previous = $week->submission_open_until?->toDateString();

        $week->update(['submission_open_until' => $until->toDateString()]);

        $this->audit->log($actor, 'week.submission_opened', $week, [
            'submission_open_until' => $previous,
        ], [
            'submission_open_until' => $until->toDateString(),
            'reason' => $reason,
            'source' => $source,
            'previous_until' => $previous,
        ]);
    }

    /**
     * A week the bulk extension may open: a draft week whose natural window
     * has closed and that has never been extended. Already extended weeks
     * (an active or expired window) keep their own history and are handled
     * individually; submitted/checked weeks are never touched.
     */
    private function isBulkEligible(DiaryWeek $week): bool
    {
        return $week->status === DiaryWeekStatus::Draft
            && $week->submission_open_until === null
            && SubmissionWindow::canBeOpened($week);
    }

    private function store(DiaryWeek $week, UploadedFile $file, string $slot): string
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => __('messages.weeks.file_type'),
            ]);
        }

        $path = $file->storeAs(
            'diaries/'.$week->diary_id.'/weeks/'.$week->id.'/'.$slot,
            $file->hashName(),
            'local',
        );

        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => __('messages.common.file_save_failed'),
            ]);
        }

        return $path;
    }
}
