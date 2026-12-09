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
use App\Services\Notifications\PracticeNotificationService;
use App\Support\DataScope;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PracticeNotificationService $notifications,
        private readonly Gate $gate,
    ) {}

    public function uploadReport(DiaryWeek $week, UploadedFile $file, User $actor): DiaryWeek
    {
        /** @var string|null $path */
        $path = null;

        try {
            $oldPath = DB::transaction(function () use ($week, $file, $actor, &$path): ?string {
                $locked = $this->lockWeek($week);
                $this->assertOpenDraft($locked);
                $this->gate->forUser($actor)->authorize('uploadReport', $locked);
                $old = $locked->report_path;

                // Keep the old file until the new one is stored and the row is updated.
                $path = $this->store($locked, $file);

                $locked->update(['report_path' => $path]);

                $this->audit->log(
                    $actor,
                    $old === null ? 'week.report_uploaded' : 'week.report_replaced',
                    $locked,
                    $old === null ? [] : ['report_path' => $old],
                    ['report_path' => $path],
                );

                return $old;
            });
        } catch (\Throwable $exception) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        if ($oldPath !== null && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
        }

        return $week->refresh()->load('diary');
    }

    public function deleteReport(DiaryWeek $week, User $actor): DiaryWeek
    {
        $path = DB::transaction(function () use ($week, $actor): ?string {
            $locked = $this->lockWeek($week);
            $this->assertOpenDraft($locked);
            $this->gate->forUser($actor)->authorize('deleteReport', $locked);
            $path = $locked->report_path;

            if ($path !== null) {
                $this->audit->log($actor, 'week.report_deleted', $locked, [
                    'report_path' => $path,
                ]);

                $locked->update(['report_path' => null]);
            }

            return $path;
        });

        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }

        return $week->refresh()->load('diary');
    }

    public function check(DiaryWeek $week, ?string $comment, User $actor): DiaryWeek
    {
        $this->assertCommentLength($comment, 'reviewer_comment');

        $updated = DB::transaction(function () use ($week, $comment, $actor): DiaryWeek {
            $locked = $this->lockWeek($week);
            $this->assertUnpublished($locked);

            if ($locked->status !== DiaryWeekStatus::Submitted) {
                throw ValidationException::withMessages([
                    'week' => __('messages.weeks.check_draft_only'),
                ]);
            }

            $this->gate->forUser($actor)->authorize('check', $locked);

            $locked->update([
                'status' => DiaryWeekStatus::Checked->value,
                'checked_at' => CarbonImmutable::now(),
                'reviewer_comment' => $comment,
            ]);

            $this->audit->log($actor, 'week.checked', $locked, [], [
                'number' => $locked->number,
                'reviewer_comment' => $comment,
            ]);

            return $locked->refresh()->load('diary');
        });

        $this->notifications->weekChecked($updated);

        return $updated;
    }

    public function returnWeek(
        DiaryWeek $week,
        string $comment,
        CarbonImmutable $until,
        User $actor,
    ): DiaryWeek {
        $this->assertCommentLength($comment, 'reviewer_comment');

        $updated = DB::transaction(function () use ($week, $comment, $until, $actor): DiaryWeek {
            $locked = $this->lockWeek($week);
            $this->assertUnpublished($locked);

            if (! in_array($locked->status, [DiaryWeekStatus::Submitted, DiaryWeekStatus::Checked], true)) {
                throw ValidationException::withMessages([
                    'week' => __('messages.weeks.return_state'),
                ]);
            }

            $this->gate->forUser($actor)->authorize('returnWeek', $locked);

            $wasChecked = $locked->status === DiaryWeekStatus::Checked;

            $locked->update([
                'status' => DiaryWeekStatus::Draft->value,
                'checked_at' => null,
                'reviewer_comment' => $comment,
                'submission_open_until' => $until->toDateString(),
            ]);

            $this->audit->log($actor, $wasChecked ? 'week.reopened' : 'week.returned', $locked, [], [
                'number' => $locked->number,
                'reviewer_comment' => $comment,
                'submission_open_until' => $until->toDateString(),
            ]);

            return $locked->refresh()->load('diary');
        });

        $this->notifications->weekReturned($updated);

        return $updated;
    }

    public function submit(DiaryWeek $week, User $actor): DiaryWeek
    {
        $updated = DB::transaction(function () use ($week, $actor): DiaryWeek {
            $locked = $this->lockWeek($week);

            if ($locked->status !== DiaryWeekStatus::Draft) {
                throw ValidationException::withMessages([
                    'week' => __('messages.weeks.already_submitted'),
                ]);
            }

            $this->assertOpenDraft($locked);
            $this->gate->forUser($actor)->authorize('submit', $locked);

            if ($locked->report_path === null) {
                throw ValidationException::withMessages([
                    'report' => __('messages.weeks.report_required'),
                ]);
            }

            $locked->update([
                'status' => DiaryWeekStatus::Submitted->value,
                'submitted_at' => CarbonImmutable::now(),
                'checked_at' => null,
            ]);

            $this->audit->log($actor, 'week.submitted', $locked, [], [
                'number' => $locked->number,
            ]);

            return $locked->refresh()->load('diary');
        });

        $this->notifications->weekSubmitted($updated, $actor);

        return $updated;
    }

    /**
     * Opens (or extends) the submission window of a single week. The opening
     * lands in the audit trail together with the update in one transaction.
     */
    public function openSubmission(
        DiaryWeek $week,
        CarbonImmutable $until,
        User $actor,
    ): DiaryWeek {
        return DB::transaction(function () use ($week, $until, $actor): DiaryWeek {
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
            $this->gate->forUser($actor)->authorize('openSubmission', $locked);
            $this->openSubmissionWindow($locked, $until, $actor, 'single');

            $refreshed = $locked->refresh();
            $refreshed->setRelation('diary', $diary);

            return $refreshed;
        });
    }

    /**
     * Opens every closed draft week of the selected diaries until a common
     * deadline; a week extended earlier can be extended again after expiry.
     * Authorization is all-or-nothing: one
     * out-of-scope diary rejects the whole request before anything is written;
     * eligibility is re-checked on locked rows and merely reported as skipped.
     *
     * @param  list<int>  $diaryIds
     * @return array{opened: int, weeks: list<DiaryWeek>, skipped: list<array{diary_id: int, reason: string}>}
     */
    public function openSubmissionForDiaries(
        array $diaryIds,
        CarbonImmutable $until,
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

        [$weeks, $skipped] = DB::transaction(function () use ($ids, $until, $actor): array {
            // Stable lock order (id ascending) for overlapping batches:
            // diaries first, then only the candidate weeks. Locking just the
            // draft/never-extended rows keeps submit/check/return of other
            // weeks unblocked and serialises with publish/date edits via the
            // diary lock.
            Diary::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            DiaryWeek::query()
                ->whereIn('diary_id', $ids)
                ->where('status', DiaryWeekStatus::Draft->value)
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
                    $this->gate->forUser($actor)->authorize('openSubmission', $week);

                    $this->openSubmissionWindow($week, $until, $actor, 'bulk');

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
            /** @var Diary $diary */
            $diary = Diary::query()->whereKey($week->diary_id)->lockForUpdate()->firstOrFail();

            /** @var DiaryWeek $locked */
            $locked = DiaryWeek::query()
                ->whereKey($week->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $locked->setRelation('diary', $diary);

            $this->assertUnpublished($locked);
            $this->gate->forUser($actor)->authorize('closeSubmission', $locked);

            $before = ['submission_open_until' => $locked->submission_open_until?->toDateString()];

            $locked->update(['submission_open_until' => null]);

            $this->audit->log($actor, 'week.submission_closed', $locked, $before);

            return $locked->refresh()->load('diary');
        });
    }

    public function updateComment(DiaryWeek $week, ?string $comment, User $actor): DiaryWeek
    {
        $this->assertCommentLength($comment, 'student_comment');

        return DB::transaction(function () use ($week, $comment, $actor): DiaryWeek {
            $locked = $this->lockWeek($week);
            $this->assertOpenDraft($locked);
            $this->gate->forUser($actor)->authorize('update', $locked);
            $before = ['student_comment' => $locked->student_comment];

            $locked->update(['student_comment' => $comment]);

            $this->audit->log($actor, 'week.comment_updated', $locked, $before, [
                'student_comment' => $comment,
            ]);

            return $locked->refresh()->load('diary');
        });
    }

    /**
     * Enforces the 500-character comment limit even when a service is called
     * directly, without the HTTP FormRequest.
     */
    private function assertCommentLength(?string $comment, string $field): void
    {
        if ($comment !== null && Str::length($comment) > 500) {
            throw ValidationException::withMessages([
                $field => __('messages.validation.comment.max'),
            ]);
        }
    }

    /**
     * Re-checks the student-write state on the locked row. The policy already
     * checked it before the request reached the service, but a concurrent
     * close or status change must not let an upload/comment/submit land after
     * the window is gone.
     */
    private function assertOpenDraft(DiaryWeek $week): void
    {
        $this->assertUnpublished($week);

        if (! SubmissionWindow::isOpen($week)) {
            throw ValidationException::withMessages([
                'week' => __('messages.diaries.window_state_changed'),
            ]);
        }
    }

    /**
     * A concurrent publication must close every ordinary week write even when
     * the policy passed on the model loaded before the lock.
     */
    private function assertUnpublished(DiaryWeek $week): void
    {
        if ($week->diary?->final_grade !== null) {
            throw ValidationException::withMessages([
                'week' => __('messages.diaries.published_period_locked'),
            ]);
        }
    }

    /**
     * Serialises week writes with period correction and the other week
     * mutations. The diary is locked first so publication/reviewer composition
     * and every week write share one lock order. Must be called inside a
     * transaction so the locks are held until commit.
     */
    private function lockWeek(DiaryWeek $week): DiaryWeek
    {
        /** @var Diary $diary */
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

        return $locked;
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
        User $actor,
        string $source,
    ): void {
        $previous = $week->submission_open_until?->toDateString();

        $week->update(['submission_open_until' => $until->toDateString()]);

        $this->audit->log($actor, 'week.submission_opened', $week, [
            'submission_open_until' => $previous,
        ], [
            'submission_open_until' => $until->toDateString(),
            'source' => $source,
            'previous_until' => $previous,
        ]);
    }

    /**
     * A week the bulk extension may open: a draft week whose effective
     * deadline has already passed. A previously extended week becomes
     * eligible again after its extension expires (088 repeat extension);
     * active windows, submitted/checked weeks and future weeks are never
     * touched.
     */
    private function isBulkEligible(DiaryWeek $week): bool
    {
        return $week->status === DiaryWeekStatus::Draft
            && SubmissionWindow::state($week) === SubmissionWindow::STATE_CLOSED;
    }

    private function store(DiaryWeek $week, UploadedFile $file): string
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => __('messages.weeks.file_type'),
            ]);
        }

        $path = $file->storeAs(
            'diaries/'.$week->diary_id.'/weeks/'.$week->id.'/report',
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
