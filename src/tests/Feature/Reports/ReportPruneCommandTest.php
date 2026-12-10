<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\ReportExportStatus;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportPruneCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_deletes_old_exports_and_their_files(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();

        $old = $this->export($user, 'report-exports/1.xlsx');
        $old->forceFill(['created_at' => now()->subDays(10)])->save();

        $fresh = $this->export($user, 'report-exports/2.xlsx');

        Storage::disk('local')->put('report-exports/1.xlsx', 'old');
        Storage::disk('local')->put('report-exports/2.xlsx', 'fresh');

        $this->assertSame(0, Artisan::call('reports:prune', ['--days' => 7]));

        $this->assertDatabaseMissing('report_exports', ['id' => $old->id]);
        $this->assertDatabaseHas('report_exports', ['id' => $fresh->id]);
        Storage::disk('local')->assertMissing('report-exports/1.xlsx');
        Storage::disk('local')->assertExists('report-exports/2.xlsx');
    }

    public function test_dry_run_keeps_rows_and_files(): void
    {
        Storage::fake('local');

        $export = $this->export(User::factory()->create(), 'report-exports/1.xlsx');
        $export->forceFill(['created_at' => now()->subDays(10)])->save();
        Storage::disk('local')->put('report-exports/1.xlsx', 'old');

        $this->assertSame(0, Artisan::call('reports:prune', ['--dry-run' => true]));

        $this->assertDatabaseHas('report_exports', ['id' => $export->id]);
        Storage::disk('local')->assertExists('report-exports/1.xlsx');
    }

    public function test_invalid_days_are_rejected(): void
    {
        $this->assertSame(1, Artisan::call('reports:prune', ['--days' => '0']));
    }

    private function export(User $user, string $path): ReportExport
    {
        return ReportExport::query()->create([
            'user_id' => $user->id,
            'role' => 'admin',
            'locale' => 'ru',
            'report' => 'performance',
            'status' => ReportExportStatus::Completed,
            'path' => $path,
        ]);
    }
}
