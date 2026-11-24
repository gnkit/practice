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
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => 'Недопустимый тип файла.',
            ]);
        }

        $old = $week->report_path;

        if ($old !== null) {
            Storage::disk('local')->delete($old);
        }

        $path = $file->storeAs(
            'diaries/'.$week->diary_id.'/weeks/'.$week->id.'/report',
            $file->hashName(),
            'local',
        );

        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => 'Не удалось сохранить файл.',
            ]);
        }

        $week->update(['report_path' => $path]);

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
        if ($week->report_path === null) {
            return $week->refresh()->load('diary');
        }

        $this->audit->log($actor, 'week.report_deleted', $week, [
            'report_path' => $week->report_path,
        ]);

        Storage::disk('local')->delete($week->report_path);
        $week->update(['report_path' => null]);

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
}
