<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Models\DiaryWeek;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DiaryWeekDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_a_week_removes_its_report_file_after_commit(): void
    {
        Storage::fake('local');
        $path = 'diaries/1/report.pdf';
        Storage::disk('local')->put($path, 'report');
        $week = DiaryWeek::factory()->create(['report_path' => $path]);

        $week->delete();

        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseMissing('diary_weeks', ['id' => $week->id]);
    }

    public function test_rollback_keeps_the_week_and_its_report_file(): void
    {
        Storage::fake('local');
        $path = 'diaries/1/report.pdf';
        Storage::disk('local')->put($path, 'report');
        $week = DiaryWeek::factory()->create(['report_path' => $path]);

        try {
            DB::transaction(function () use ($week): void {
                $week->delete();
                throw new \RuntimeException('rollback');
            });
            $this->fail('Expected the transaction to roll back.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('rollback', $exception->getMessage());
        }

        $this->assertDatabaseHas('diary_weeks', ['id' => $week->id, 'report_path' => $path]);
        Storage::disk('local')->assertExists($path);
    }
}
