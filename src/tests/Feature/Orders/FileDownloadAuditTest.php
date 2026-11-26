<?php

declare(strict_types=1);

namespace Tests\Feature\Orders;

use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\DiaryWeek;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class FileDownloadAuditTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    public function test_admin_download_of_order_document_writes_audit(): void
    {
        $order = Order::factory()->create();
        $path = "orders/{$order->id}/prikaz.pdf";
        Storage::disk('local')->put($path, 'document body');
        $order->update(['document_path' => $path]);

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->get("/api/v1/orders/{$order->id}/document")
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.document_downloaded',
            'entity_type' => Order::class,
            'entity_id' => $order->id,
            'user_id' => $admin->id,
        ]);
    }

    public function test_student_and_reviewer_downloads_of_report_write_audit(): void
    {
        [$week, $student, $tutor] = $this->weekWithFiles();

        $this->actingAs($student)
            ->get("/api/v1/diary-weeks/{$week->id}/report/download")
            ->assertOk();

        $this->actingAs($tutor)
            ->get("/api/v1/diary-weeks/{$week->id}/report/download")
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'week.report_downloaded',
            'entity_type' => DiaryWeek::class,
            'entity_id' => $week->id,
            'user_id' => $student->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'week.report_downloaded',
            'entity_type' => DiaryWeek::class,
            'entity_id' => $week->id,
            'user_id' => $tutor->id,
        ]);
    }

    public function test_explanation_download_writes_audit(): void
    {
        [$week, $student] = $this->weekWithFiles();
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->get("/api/v1/diary-weeks/{$week->id}/explanation/download")
            ->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'week.explanation_downloaded',
            'entity_type' => DiaryWeek::class,
            'entity_id' => $week->id,
            'user_id' => $admin->id,
        ]);

        $this->actingAs($student)
            ->get("/api/v1/diary-weeks/{$week->id}/explanation/download")
            ->assertOk();

        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_download_of_a_missing_file_writes_no_audit(): void
    {
        $order = Order::factory()->create(['document_path' => 'orders/missing.pdf']);
        [$week] = $this->weekWithFiles();
        $week->update([
            'report_path' => 'diaries/missing-report.pdf',
            'explanation_path' => 'diaries/missing-explanation.pdf',
        ]);

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->get("/api/v1/orders/{$order->id}/document")
            ->assertNotFound();

        $this->actingAs($admin)
            ->get("/api/v1/diary-weeks/{$week->id}/report/download")
            ->assertNotFound();

        $this->actingAs($admin)
            ->get("/api/v1/diary-weeks/{$week->id}/explanation/download")
            ->assertNotFound();

        $this->assertDatabaseMissing('audit_logs', ['action' => 'order.document_downloaded']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'week.report_downloaded']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'week.explanation_downloaded']);
    }

    public function test_download_without_access_writes_no_audit(): void
    {
        [$week] = $this->weekWithFiles();
        $order = Order::factory()->create();
        $path = "orders/{$order->id}/prikaz.pdf";
        Storage::disk('local')->put($path, 'document body');
        $order->update(['document_path' => $path]);

        $outsider = $this->userWithRole('student');

        $this->actingAs($outsider)
            ->get("/api/v1/diary-weeks/{$week->id}/report/download")
            ->assertForbidden();

        $this->actingAs($outsider)
            ->get("/api/v1/diary-weeks/{$week->id}/explanation/download")
            ->assertForbidden();

        $this->actingAs($outsider)
            ->get("/api/v1/orders/{$order->id}/document")
            ->assertForbidden();

        $this->assertDatabaseMissing('audit_logs', ['action' => 'week.report_downloaded']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'week.explanation_downloaded']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'order.document_downloaded']);
    }

    /**
     * @return array{DiaryWeek, User, User}
     */
    private function weekWithFiles(): array
    {
        $student = $this->userWithRole('student');
        $tutor = $this->userWithRole('teacher');

        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'tutor_id' => $tutor->id,
        ]);
        $diary = Diary::factory()->create(['assignment_id' => $assignment->id]);
        DiaryReviewer::factory()->create(['diary_id' => $diary->id, 'user_id' => $tutor->id]);

        $week = DiaryWeek::factory()->create(['diary_id' => $diary->id]);

        $reportPath = "diaries/{$diary->id}/weeks/{$week->id}/report.pdf";
        $explanationPath = "diaries/{$diary->id}/weeks/{$week->id}/explanation.pdf";
        Storage::disk('local')->put($reportPath, 'report body');
        Storage::disk('local')->put($explanationPath, 'explanation body');

        $week->update([
            'report_path' => $reportPath,
            'explanation_path' => $explanationPath,
        ]);

        return [$week, $student, $tutor];
    }
}
