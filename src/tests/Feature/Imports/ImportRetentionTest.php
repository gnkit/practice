<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use App\Models\ImportBatch;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsSpreadsheets;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ImportRetentionTest extends TestCase
{
    use BuildsSpreadsheets;
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_commit_clears_row_level_pii_and_keeps_totals(): void
    {
        $admin = $this->userWithRole('admin');

        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Email'],
            ['990101300199', 'Тестов', 'Студент', 'import-pii@example.test'],
        ];

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rows.0.action', 'create')
            ->assertJsonPath('data.rows.0.iin', '990101300199')
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', 'committed')
            ->assertJsonPath('data.rows', null)
            ->assertJsonPath('data.counts.created', 1)
            ->assertJsonPath('data.counts.errors', 0);

        $batch = ImportBatch::query()->findOrFail($batchId);

        $this->assertNull($batch->rows);
        $this->assertSame(1, $batch->counts['created']);
        $this->assertStringNotContainsString('990101300199', (string) json_encode($batch->toArray()));
        $this->assertStringNotContainsString('import-pii@example.test', (string) json_encode($batch->toArray()));
    }

    public function test_preview_keeps_rows_until_commit(): void
    {
        $admin = $this->userWithRole('admin');

        $rows = [
            ['ИИН', 'Фамилия', 'Имя'],
            ['990101300198', 'Чернов', 'Студент'],
        ];

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->json('data.id');

        $batch = ImportBatch::query()->findOrFail($batchId);

        $this->assertNotNull($batch->rows);
        $this->assertSame('990101300198', $batch->rows[0]['iin']);
    }

    public function test_prune_deletes_only_old_unfinished_batches_and_their_files(): void
    {
        $now = CarbonImmutable::parse('2026-12-10 12:00:00');
        CarbonImmutable::setTestNow($now);

        $oldPreview = $this->batch('previewed', 'imports/old-preview.xlsx', $now->subDays(20));
        $oldFailed = $this->batch('failed', 'imports/old-failed.xlsx', $now->subDays(20));
        $recentPreview = $this->batch('previewed', 'imports/recent.xlsx', $now->subDays(2));
        $oldCommitted = $this->batch('committed', null, $now->subDays(20));

        foreach (['imports/old-preview.xlsx', 'imports/old-failed.xlsx', 'imports/recent.xlsx'] as $path) {
            Storage::disk('local')->put($path, 'row data');
        }

        Log::spy();

        $this->assertSame(0, Artisan::call('imports:prune', ['--days' => 14]));

        $this->assertDatabaseMissing('import_batches', ['id' => $oldPreview]);
        $this->assertDatabaseMissing('import_batches', ['id' => $oldFailed]);
        $this->assertDatabaseHas('import_batches', ['id' => $recentPreview]);
        $this->assertDatabaseHas('import_batches', ['id' => $oldCommitted]);

        Storage::disk('local')->assertMissing('imports/old-preview.xlsx');
        Storage::disk('local')->assertMissing('imports/old-failed.xlsx');
        Storage::disk('local')->assertExists('imports/recent.xlsx');

        Log::shouldHaveReceived('info')->once();
    }

    public function test_dry_run_counts_without_deleting_or_logging(): void
    {
        $now = CarbonImmutable::parse('2026-12-10 12:00:00');
        CarbonImmutable::setTestNow($now);

        $batch = $this->batch('previewed', 'imports/dry-run.xlsx', $now->subDays(20));
        Storage::disk('local')->put('imports/dry-run.xlsx', 'row data');

        Log::spy();

        $this->assertSame(0, Artisan::call('imports:prune', [
            '--days' => 14,
            '--dry-run' => true,
        ]));

        $this->assertDatabaseHas('import_batches', ['id' => $batch]);
        Storage::disk('local')->assertExists('imports/dry-run.xlsx');
        Log::shouldNotHaveReceived('info');
        $this->assertStringContainsString('dry run', Artisan::output());
    }

    public function test_default_retention_comes_from_config(): void
    {
        $this->assertSame(14, (int) config('imports.retention_days'));
    }

    public function test_invalid_days_option_fails(): void
    {
        $this->assertSame(1, Artisan::call('imports:prune', ['--days' => '0']));
        $this->assertSame(1, Artisan::call('imports:prune', ['--days' => 'abc']));
    }

    private function batch(string $status, ?string $filePath, CarbonImmutable $createdAt): int
    {
        return (int) DB::table('import_batches')->insertGetId([
            'type' => 'students',
            'file_name' => 'students.xlsx',
            'file_path' => $filePath,
            'status' => $status,
            'rows' => json_encode([['iin' => '990101300197', 'action' => 'create']]),
            'counts' => json_encode(['created' => 1, 'updated' => 0, 'skipped' => 0, 'errors' => 0]),
            'created_by' => null,
            'created_at' => $createdAt->toDateTimeString(),
            'updated_at' => $createdAt->toDateTimeString(),
        ]);
    }
}
