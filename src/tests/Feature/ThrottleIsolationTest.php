<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Diary;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * Every throttled route owns its limiter key: a burst on one feature must not
 * spend another feature's budget. The prefix is the third `throttle:` argument
 * (105).
 */
class ThrottleIsolationTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private Diary $diary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($faculty, $department, $group);
        $tutor = $this->userWithRole('teacher');

        $this->admin = $this->userWithRole('admin');
        $this->diary = $this->reportDiary($student, $tutor);
    }

    public function test_reviewer_options_burst_does_not_spend_the_export_budget(): void
    {
        for ($request = 0; $request < 60; $request++) {
            $this->actingAs($this->admin)
                ->getJson("/api/v1/diaries/{$this->diary->id}/reviewer-options")
                ->assertOk();
        }

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$this->diary->id}/reviewer-options")
            ->assertStatus(429);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance/export')
            ->assertOk();
    }

    public function test_user_search_burst_does_not_spend_the_export_budget(): void
    {
        for ($request = 0; $request < 120; $request++) {
            $this->actingAs($this->admin)
                ->getJson('/api/v1/users')
                ->assertOk();
        }

        $this->actingAs($this->admin)
            ->getJson('/api/v1/users')
            ->assertStatus(429);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance/export')
            ->assertOk();
    }

    public function test_report_exports_keep_a_shared_ten_per_minute_budget(): void
    {
        for ($request = 0; $request < 10; $request++) {
            $this->actingAs($this->admin)
                ->getJson('/api/v1/reports/performance/export')
                ->assertOk();
        }

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance/export')
            ->assertStatus(429);

        // The same budget is shared across report types, not per endpoint.
        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/grade-sheet/export')
            ->assertStatus(429);
    }
}
