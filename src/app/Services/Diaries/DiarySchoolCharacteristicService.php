<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Models\Diary;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class DiarySchoolCharacteristicService
{
    /** @var list<string> */
    private const ALLOWED_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png', 'zip',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Gate $gate,
    ) {}

    public function updateText(Diary $diary, ?string $text, User $actor): Diary
    {
        $this->gate->authorize('manageSchoolCharacteristic', $diary);

        DB::transaction(function () use ($diary, $text, $actor): void {
            $before = ['school_characteristic' => $diary->school_characteristic];

            $diary->update(['school_characteristic' => $text]);

            $this->audit->log($actor, 'diary.school_characteristic_updated', $diary, $before, [
                'school_characteristic' => $text,
            ]);
        });

        return $diary->refresh();
    }

    public function upload(Diary $diary, UploadedFile $file, User $actor): Diary
    {
        $this->gate->authorize('manageSchoolCharacteristic', $diary);

        $old = $diary->school_characteristic_path;

        // Keep the old file until the new one is stored and the row is updated.
        $path = $this->store($diary, $file);

        try {
            DB::transaction(function () use ($diary, $path, $old, $actor): void {
                $diary->update(['school_characteristic_path' => $path]);

                $this->audit->log(
                    $actor,
                    'diary.school_characteristic_uploaded',
                    $diary,
                    $old === null ? [] : ['school_characteristic_path' => $old],
                    ['school_characteristic_path' => $path],
                );
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }

        if ($old !== null && $old !== $path) {
            Storage::disk('local')->delete($old);
        }

        return $diary->refresh();
    }

    public function deleteFile(Diary $diary, User $actor): Diary
    {
        $this->gate->authorize('manageSchoolCharacteristic', $diary);

        $path = $diary->school_characteristic_path;

        if ($path === null) {
            return $diary->refresh();
        }

        DB::transaction(function () use ($diary, $path, $actor): void {
            $diary->update(['school_characteristic_path' => null]);

            $this->audit->log($actor, 'diary.school_characteristic_deleted', $diary, [
                'school_characteristic_path' => $path,
            ]);
        });

        Storage::disk('local')->delete($path);

        return $diary->refresh();
    }

    private function store(Diary $diary, UploadedFile $file): string
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (! in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                'file' => __('messages.weeks.file_type'),
            ]);
        }

        $path = $file->storeAs(
            'diaries/'.$diary->id.'/school/characteristic',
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
