<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\AttachmentType;
use App\Enums\DiaryWeekStatus;
use App\Models\Attachment;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

final class DiaryWeekService
{
    public const MAX_FILES = 10;

    public function __construct(private readonly AuditLogger $audit) {}

    public function attach(
        DiaryWeek $week,
        UploadedFile $file,
        AttachmentType $type,
        User $actor,
    ): Attachment {
        $count = $week->attachments()->count();

        if ($count >= self::MAX_FILES) {
            throw ValidationException::withMessages([
                'file' => 'На одну неделю можно загрузить не больше '.self::MAX_FILES.' файлов.',
            ]);
        }

        $path = $file->storeAs(
            'diaries/'.$week->diary_id.'/weeks/'.$week->id,
            $file->hashName(),
            'local',
        );

        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => 'Не удалось сохранить файл.',
            ]);
        }

        /** @var Attachment $attachment */
        $attachment = $week->attachments()->create([
            'type' => $type->value,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => (string) $file->getClientMimeType(),
            'size' => (int) $file->getSize(),
            'uploaded_by' => $actor->id,
        ]);

        $this->audit->log($actor, 'attachment.uploaded', $attachment, [], [
            'diary_week_id' => $week->id,
            'type' => $type->value,
        ]);

        return $attachment;
    }

    public function deleteAttachment(Attachment $attachment, User $actor): void
    {
        $this->audit->log($actor, 'attachment.deleted', $attachment, [
            'original_name' => $attachment->original_name,
            'type' => $attachment->type->value,
        ]);

        Storage::disk('local')->delete($attachment->path);
        $attachment->delete();
    }

    public function submit(DiaryWeek $week, User $actor): DiaryWeek
    {
        if ($week->status !== DiaryWeekStatus::Draft) {
            throw ValidationException::withMessages([
                'week' => 'Неделя уже отправлена.',
            ]);
        }

        $hasReport = $week->attachments()
            ->where('type', AttachmentType::Report->value)
            ->exists();

        if (! $hasReport) {
            throw ValidationException::withMessages([
                'attachments' => 'Приложите отчёт перед отправкой недели.',
            ]);
        }

        $week->update([
            'status' => DiaryWeekStatus::Submitted->value,
            'submitted_at' => now(),
        ]);

        $this->audit->log($actor, 'week.submitted', $week, [], [
            'number' => $week->number,
            'submitted_at' => $week->submitted_at?->toIso8601String(),
        ]);

        return $week->refresh()->load(['diary', 'attachments']);
    }

    public function updateComment(DiaryWeek $week, ?string $comment, User $actor): DiaryWeek
    {
        $before = ['student_comment' => $week->student_comment];

        $week->update(['student_comment' => $comment]);

        $this->audit->log($actor, 'week.comment_updated', $week, $before, [
            'student_comment' => $comment,
        ]);

        return $week->refresh()->load(['diary', 'attachments']);
    }
}
