<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\Faculty;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DiaryScopeTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private Faculty $facultyA;

    private Faculty $facultyB;

    private User $tutor;

    private User $studentA;

    private User $studentB;

    private Diary $diaryA;

    private Diary $diaryB;

    private DiaryWeek $weekA;

    private DiaryWeek $weekB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');

        [$this->facultyA, $departmentA, , $groupA] = $this->academicUnit('Факультет А');
        [$this->facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');

        $this->tutor = $this->userWithRole('teacher');

        $this->studentA = $this->reportStudent($this->facultyA, $departmentA, $groupA, 'Студентов А');
        $this->studentB = $this->reportStudent($this->facultyB, $departmentB, $groupB, 'Студентов Б');

        $this->diaryA = $this->reportDiary($this->studentA, $this->tutor);
        $this->diaryB = $this->reportDiary($this->studentB, $this->tutor);

        $this->weekA = $this->weekWithFiles($this->diaryA);
        $this->weekB = $this->weekWithFiles($this->diaryB);
    }

    private function deanForFaculty(Faculty $faculty): User
    {
        return $this->userWithRole('dean', ['faculty_id' => $faculty->id]);
    }

    private function weekWithFiles(Diary $diary): DiaryWeek
    {
        $week = DiaryWeek::factory()->create([
            'diary_id' => $diary->id,
            'number' => 1,
        ]);

        $reportPath = "diaries/{$diary->id}/weeks/{$week->id}/report.pdf";
        $explanationPath = "diaries/{$diary->id}/weeks/{$week->id}/explanation.pdf";
        Storage::disk('local')->put($reportPath, 'report body');
        Storage::disk('local')->put($explanationPath, 'explanation body');

        $week->update([
            'report_path' => $reportPath,
            'explanation_path' => $explanationPath,
        ]);

        return $week;
    }

    public function test_dean_sees_only_diaries_of_own_faculty(): void
    {
        $this->actingAs($this->deanForFaculty($this->facultyA))
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->diaryA->id);
    }

    public function test_dean_cannot_open_foreign_diary(): void
    {
        $this->actingAs($this->deanForFaculty($this->facultyA))
            ->getJson("/api/v1/diaries/{$this->diaryB->id}")
            ->assertForbidden();
    }

    public function test_dean_cannot_download_foreign_report(): void
    {
        $this->actingAs($this->deanForFaculty($this->facultyA))
            ->get("/api/v1/diary-weeks/{$this->weekB->id}/report/download")
            ->assertForbidden();
    }

    public function test_dean_cannot_download_foreign_explanation(): void
    {
        $this->actingAs($this->deanForFaculty($this->facultyA))
            ->get("/api/v1/diary-weeks/{$this->weekB->id}/explanation/download")
            ->assertForbidden();
    }

    public function test_dean_without_scope_sees_empty_list_and_cannot_open_card(): void
    {
        $dean = $this->userWithRole('dean');

        $this->actingAs($dean)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($dean)
            ->getJson("/api/v1/diaries/{$this->diaryA->id}")
            ->assertForbidden();
    }

    public function test_umo_and_ccibp_see_all_diaries_and_files(): void
    {
        foreach (['umo', 'ccibp'] as $role) {
            $this->actingAs($this->userWithRole($role))
                ->getJson('/api/v1/diaries')
                ->assertOk()
                ->assertJsonCount(2, 'data');

            $this->actingAs($this->userWithRole($role))
                ->get("/api/v1/diary-weeks/{$this->weekB->id}/report/download")
                ->assertOk();
        }
    }

    public function test_admin_with_scope_sees_all_diaries(): void
    {
        $admin = $this->userWithRole('admin', ['faculty_id' => $this->facultyA->id]);

        $this->actingAs($admin)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($admin)
            ->get("/api/v1/diary-weeks/{$this->weekB->id}/report/download")
            ->assertOk();
    }

    public function test_student_sees_only_own_diary(): void
    {
        $this->actingAs($this->studentA)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->diaryA->id);
    }

    public function test_teacher_sees_only_reviewed_diaries(): void
    {
        $this->reportReviewer($this->diaryA, $this->tutor);

        $this->actingAs($this->tutor)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->diaryA->id);
    }

    public function test_external_reviewer_cannot_view_foreign_diary(): void
    {
        $external = $this->userWithRole('subject_teacher');
        $this->reportReviewer($this->diaryA, $external);

        $this->actingAs($external)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->diaryA->id);

        $this->actingAs($external)
            ->getJson("/api/v1/diaries/{$this->diaryB->id}")
            ->assertForbidden();
    }

    public function test_student_with_staff_permission_keeps_own_diary_and_does_not_see_foreign(): void
    {
        $this->studentA->givePermissionTo('orders.view');

        $this->actingAs($this->studentA)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->diaryA->id);

        $this->actingAs($this->studentA)
            ->getJson("/api/v1/diaries/{$this->diaryB->id}")
            ->assertForbidden();
    }

    public function test_student_with_diaries_view_all_sees_all_diaries(): void
    {
        $this->studentA->givePermissionTo('diaries.view_all');

        $this->actingAs($this->studentA)
            ->getJson('/api/v1/diaries')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->studentA)
            ->getJson("/api/v1/diaries/{$this->diaryB->id}")
            ->assertOk();
    }
}
