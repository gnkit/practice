<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DiaryWeekService
{
    /** @var list<string> */
    private const ALLOWED_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip',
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
                'week' => 'Проверить можно только отправленную неделю.',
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
                'week' => 'Вернуть можно только отправленную или проверенную неделю.',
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
                'week' => 'Неделя уже отправлена.',
            ]);
        }

        if ($week->report_path === null) {
            throw ValidationException::withMessages([
                'report' => 'Приложите отчёт перед отправкой недели.',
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

    public function openSubmission(
        DiaryWeek $week,
        CarbonImmutable $until,
        User $actor,
    ): DiaryWeek {
        $before = ['submission_open_until' => $week->submission_open_until?->toDateString()];

        $week->update(['submission_open_until' => $until->toDateString()]);

        $this->audit->log($actor, 'week.submission_opened', $week, $before, [
            'submission_open_until' => $until->toDateString(),
        ]);

        return $week->refresh()->load('diary');
    }

    public function closeSubmission(DiaryWeek $week, User $actor): DiaryWeek
    {
        $before = ['submission_open_until' => $week->submission_open_until?->toDateString()];

        $week->update(['submission_open_until' => null]);

        $this->audit->log($actor, 'week.submission_closed', $week, $before);

        return $week->refresh()->load('diary');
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

    private function store(DiaryWeek $week, UploadedFile $file, string $slot): string
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => 'Недопустимый тип файла.',
            ]);
        }

        $path = $file->storeAs(
            'diaries/'.$week->diary_id.'/weeks/'.$week->id.'/'.$slot,
            $file->hashName(),
            'local',
        );

        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => 'Не удалось сохранить файл.',
            ]);
        }

        return $path;
    }
}
