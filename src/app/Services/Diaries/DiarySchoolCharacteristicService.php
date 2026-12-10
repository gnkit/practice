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
        'pdf', 'jpg', 'jpeg', 'png',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Gate $gate,
    ) {}

    public function upload(Diary $diary, UploadedFile $file, User $actor): Diary
    {
        $this->gate->forUser($actor)->authorize('manageSchoolCharacteristic', $diary);

        // Store after the row lock so two replacements cannot orphan a file.
        /** @var string|null $path */
        $path = null;
        /** @var string|null $old */
        $old = null;

        try {
            DB::transaction(function () use ($diary, $file, $actor, &$path, &$old): void {
                /** @var Diary $locked */
                $locked = Diary::query()
                    ->whereKey($diary->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                // The diary may have been published or lost its representative
                // after the request policy passed.
                $this->gate->forUser($actor)->authorize('manageSchoolCharacteristic', $locked);

                $path = $this->store($locked, $file);
                $old = $locked->school_characteristic_path;

                $locked->update(['school_characteristic_path' => $path]);

                $this->audit->log(
                    $actor,
                    'diary.school_characteristic_uploaded',
                    $locked,
                    $old === null ? [] : ['school_characteristic_path' => $old],
                    ['school_characteristic_path' => $path],
                );
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        if ($old !== null && $old !== $path) {
            Storage::disk('local')->delete($old);
        }

        return $diary->refresh();
    }

    public function deleteFile(Diary $diary, User $actor): Diary
    {
        $this->gate->forUser($actor)->authorize('manageSchoolCharacteristic', $diary);

        /** @var string|null $path */
        $path = DB::transaction(function () use ($diary, $actor): ?string {
            /** @var Diary $locked */
            $locked = Diary::query()
                ->whereKey($diary->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $this->gate->forUser($actor)->authorize('manageSchoolCharacteristic', $locked);

            $path = $locked->school_characteristic_path;

            if ($path === null) {
                return null;
            }

            $locked->update(['school_characteristic_path' => null]);

            $this->audit->log($actor, 'diary.school_characteristic_deleted', $locked, [
                'school_characteristic_path' => $path,
            ]);

            return $path;
        });

        if ($path !== null) {
            Storage::disk('local')->delete($path);
        }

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
