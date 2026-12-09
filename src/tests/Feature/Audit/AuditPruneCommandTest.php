<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuditPruneCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function freezeAt(string $time = '2026-12-10 12:00:00'): CarbonImmutable
    {
        $now = CarbonImmutable::parse($time);
        CarbonImmutable::setTestNow($now);

        return $now;
    }

    private function insertLogs(int $count, CarbonImmutable $createdAt, string $action = 'test.prune'): void
    {
        $rows = [];

        for ($i = 0; $i < $count; $i++) {
            $rows[] = [
                'user_id' => null,
                'action' => $action,
                'entity_type' => 'system',
                'entity_id' => null,
                'before' => null,
                'after' => null,
                'ip' => null,
                'user_agent' => null,
                'created_at' => $createdAt->toDateTimeString(),
            ];
        }

        DB::table('audit_logs')->insert($rows);
    }

    public function test_dry_run_counts_matching_rows_without_deleting_or_logging(): void
    {
        $now = $this->freezeAt();
        $cutoff = $now->subDays(30);

        $this->insertLogs(3, $cutoff->subDay(), 'test.old');
        $this->insertLogs(2, $cutoff->addDay(), 'test.new');

        Log::spy();

        $this->assertSame(0, Artisan::call('audit:prune', [
            '--days' => 30,
            '--dry-run' => true,
        ]));

        Log::shouldNotHaveReceived('info');
        $this->assertSame(5, AuditLog::query()->count());
        $output = Artisan::output();
        $this->assertStringContainsString('3', $output);
        $this->assertStringContainsString('dry run', $output);
    }

    public function test_only_rows_strictly_older_than_the_cutoff_are_deleted(): void
    {
        $now = $this->freezeAt();
        $cutoff = $now->subDays(30);

        $this->insertLogs(1, $cutoff->subSecond(), 'test.older');
        $this->insertLogs(1, $cutoff, 'test.equal');
        $this->insertLogs(1, $cutoff->addSecond(), 'test.newer');

        Log::spy();

        $this->assertSame(0, Artisan::call('audit:prune', ['--days' => 30]));

        Log::shouldHaveReceived('info')->once();
        $this->assertSame(0, AuditLog::query()->where('action', 'test.older')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'test.equal')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'test.newer')->count());
    }

    public function test_large_retention_set_is_deleted_in_chunks(): void
    {
        $now = $this->freezeAt();
        $cutoff = $now->subDays(30);

        $this->insertLogs(1201, $cutoff->subDay(), 'test.old');
        $this->insertLogs(1, $cutoff->addDay(), 'test.new');

        DB::enableQueryLog();
        $this->assertSame(0, Artisan::call('audit:prune', ['--days' => 30]));
        $deleteQueries = count(array_filter(
            DB::getQueryLog(),
            static fn (array $query): bool => str_contains($query['query'], 'delete from')
                && str_contains($query['query'], 'audit_logs'),
        ));
        DB::disableQueryLog();

        // 500 + 500 + 201: one bounded delete per chunk, not one bulk delete.
        $this->assertSame(3, $deleteQueries);
        $this->assertSame(0, AuditLog::query()->where('action', 'test.old')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'test.new')->count());
    }

    public function test_days_option_overrides_the_configured_retention(): void
    {
        $now = $this->freezeAt();
        config(['audit.retention_days' => 1095]);

        $this->insertLogs(1, $now->subDays(40), 'test.old');
        $this->insertLogs(1, $now->subDays(10), 'test.keep');

        $this->assertSame(0, Artisan::call('audit:prune', ['--days' => 30]));

        $this->assertSame(0, AuditLog::query()->where('action', 'test.old')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'test.keep')->count());
    }

    public function test_default_retention_is_three_years(): void
    {
        $this->assertSame(1095, config('audit.retention_days'));
    }

    public function test_default_retention_comes_from_config(): void
    {
        $now = $this->freezeAt();
        config(['audit.retention_days' => 45]);

        $this->insertLogs(1, $now->subDays(46), 'test.old');
        $this->insertLogs(1, $now->subDays(44), 'test.keep');

        $this->assertSame(0, Artisan::call('audit:prune'));

        $this->assertSame(0, AuditLog::query()->where('action', 'test.old')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'test.keep')->count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidDays(): array
    {
        return [
            'text' => ['abc'],
            'zero' => ['0'],
            'negative' => ['-1'],
            'fraction' => ['1.5'],
            'empty' => [''],
        ];
    }

    public function test_missing_days_value_fails_without_deleting(): void
    {
        $now = $this->freezeAt();
        $this->insertLogs(1, $now->subDays(4000), 'test.old');

        $this->assertSame(1, Artisan::call('audit:prune', ['--days' => null]));
        $this->assertSame(1, AuditLog::query()->where('action', 'test.old')->count());
    }

    #[DataProvider('invalidDays')]
    public function test_invalid_days_option_fails_without_deleting(string $days): void
    {
        $now = $this->freezeAt();
        $this->insertLogs(1, $now->subDays(4000), 'test.old');

        $this->assertSame(1, Artisan::call('audit:prune', ['--days' => $days]));
        $this->assertSame(1, AuditLog::query()->where('action', 'test.old')->count());
    }
}
