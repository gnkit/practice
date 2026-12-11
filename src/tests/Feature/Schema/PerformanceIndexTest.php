<?php

declare(strict_types=1);

namespace Tests\Feature\Schema;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PerformanceIndexTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<list<string>>
     */
    private function columns(string $table): array
    {
        return collect(Schema::getIndexes($table))
            ->map(static fn (array $index): array => $index['columns'])
            ->values()
            ->all();
    }

    public function test_diary_week_report_indexes_exist(): void
    {
        $columns = $this->columns('diary_weeks');

        $this->assertContains(['diary_id', 'status'], $columns);
        $this->assertContains(['status', 'ends_on'], $columns);
        $this->assertContains(['status', 'submission_open_until'], $columns);
    }

    public function test_diary_jobs_and_user_indexes_exist(): void
    {
        $this->assertContains(['starts_on', 'ends_on'], $this->columns('diaries'));
        $this->assertContains(['queue', 'available_at'], $this->columns('jobs'));
        $this->assertContains(['last_name', 'first_name'], $this->columns('users'));
        $this->assertContains(['status', 'created_at'], $this->columns('report_exports'));
    }
}
