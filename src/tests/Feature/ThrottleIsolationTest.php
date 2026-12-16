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

    private User $student;

    private User $tutor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $this->student = $this->reportStudent($faculty, $department, $group);
        $this->tutor = $this->userWithRole('teacher');

        $this->admin = $this->userWithRole('admin');
        $this->diary = $this->reportDiary($this->student, $this->tutor);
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

    public function test_reviewer_invite_budget_is_per_diary(): void
    {
        $second = $this->reportDiary($this->student, $this->tutor, '2026-02-01', '2026-02-14');

        for ($request = 0; $request < 10; $request++) {
            $this->actingAs($this->student)
                ->postJson("/api/v1/diaries/{$this->diary->id}/reviewers/by-iin", [
                    'iin' => $this->student->iin,
                ])
                ->assertStatus(422);
        }

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$this->diary->id}/reviewers/by-iin", [
                'iin' => $this->student->iin,
            ])
            ->assertStatus(429);

        // A different diary starts with its own ten-per-day budget.
        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$second->id}/reviewers/by-iin", [
                'iin' => $this->student->iin,
            ])
            ->assertStatus(422);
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

        // The global api budget is per user; a different admin still proves the
        // export route has its own budget.
        $this->actingAs($this->userWithRole('admin'))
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

    public function test_auth_ip_budget_ignores_the_forwarded_header(): void
    {
        for ($request = 0; $request < 10; $request++) {
            $this->withHeader('X-Forwarded-For', '10.0.0.'.$request)
                ->postJson('/api/v1/auth/login', [
                    'iin' => '99999999999'.$request,
                    'password' => 'wrong-password',
                ])
                ->assertStatus(422);
        }

        // Trusted proxies are not configured: the header must not create a
        // fresh limiter key and bypass the per-IP budget.
        $this->withHeader('X-Forwarded-For', '10.0.0.250')
            ->postJson('/api/v1/auth/login', [
                'iin' => '999999999998',
                'password' => 'wrong-password',
            ])
            ->assertStatus(429);
    }

    public function test_auth_ip_burst_does_not_spend_the_export_budget(): void
    {
        for ($request = 0; $request < 10; $request++) {
            $this->postJson('/api/v1/auth/login', [
                'iin' => '99999999999'.$request,
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', [
            'iin' => '999999999999',
            'password' => 'wrong-password',
        ])->assertStatus(429);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance/export')
            ->assertOk();
    }

    public function test_reports_read_burst_does_not_spend_the_export_budget(): void
    {
        for ($request = 0; $request < 60; $request++) {
            $this->actingAs($this->admin)
                ->getJson('/api/v1/reports/performance')
                ->assertOk();
        }

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance')
            ->assertStatus(429);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/reports/performance/export')
            ->assertOk();
    }

    public function test_dashboard_has_its_own_read_budget(): void
    {
        for ($request = 0; $request < 60; $request++) {
            $this->actingAs($this->admin)
                ->getJson('/api/v1/dashboard')
                ->assertOk();
        }

        $this->actingAs($this->admin)
            ->getJson('/api/v1/dashboard')
            ->assertStatus(429);
    }

    public function test_auth_throttle_config_is_capped_in_code(): void
    {
        $this->assertLessThanOrEqual(
            10,
            (int) explode(',', (string) config('auth.throttle'))[0],
        );
        $this->assertSame(5, (int) config('auth.account_attempts_per_minute'));
        $this->assertSame(20, (int) config('auth.account_attempts_per_hour'));
    }

    public function test_global_api_budget_is_per_user(): void
    {
        for ($request = 0; $request < 120; $request++) {
            $this->actingAs($this->admin)
                ->getJson('/api/v1/notifications/unread-count')
                ->assertOk();
        }

        $this->actingAs($this->admin)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertStatus(429);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk();
    }

    public function test_api_budget_can_be_tuned_by_config(): void
    {
        config(['auth.api_throttle_per_minute' => 2]);

        $this->actingAs($this->admin)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk();
        $this->actingAs($this->admin)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertOk();
        $this->actingAs($this->admin)
            ->getJson('/api/v1/notifications/unread-count')
            ->assertStatus(429);
    }

    public function test_bulk_assignment_budget_is_ten_per_minute(): void
    {
        for ($request = 0; $request < 10; $request++) {
            $this->actingAs($this->admin)
                ->postJson('/api/v1/assignments/bulk/preview', [])
                ->assertStatus(422);
        }

        $this->actingAs($this->admin)
            ->postJson('/api/v1/assignments/bulk/preview', [])
            ->assertStatus(429);
    }
}
