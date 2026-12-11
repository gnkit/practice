<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Diary;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Private files are removed only after the row deletion commits. Filesystem
 * I/O must never run while the diary/week rows are locked.
 */
final class DiaryObserver
{
    public function deleting(Diary $diary): void
    {
        $diary->loadMissing('weeks');

        /** @var list<string> $paths */
        $paths = [];

        foreach ($diary->weeks as $week) {
            if ($week->report_path !== null) {
                $paths[] = $week->report_path;
            }
        }

        if ($diary->school_characteristic_path !== null) {
            $paths[] = $diary->school_characteristic_path;
        }

        if ($paths === []) {
            return;
        }

        DB::afterCommit(static function () use ($paths): void {
            foreach (array_values(array_unique($paths)) as $path) {
                Storage::disk('local')->delete($path);
            }
        });
    }
}
