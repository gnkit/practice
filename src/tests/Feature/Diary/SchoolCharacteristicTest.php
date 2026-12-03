<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Models\Diary;
use App\Models\Institution;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class SchoolCharacteristicTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $tutor;

    private User $student;

    private User $external;

    private Institution $institution;

    private Diary $diary;

    private int $departmentId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Storage::fake('local');

        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');

        $this->admin = $this->userWithRole('admin');
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->reportStudent($faculty, $department, $group);
        $this->external = $this->userWithRole('external_reviewer');
        $this->institution = Institution::factory()->create();
        $this->departmentId = $department->id;

        $this->diary = $this->reportDiary(
            $this->student,
            $this->tutor,
            institution: $this->institution,
        );

        $this->reportWeek($this->diary, 1, 'checked');
        $this->reportWeek($this->diary, 2, 'checked');

        $this->diary->reviewers()->create(['user_id' => $this->tutor->id]);
        $this->diary->reviewers()->create(['user_id' => $this->external->id]);
    }

    private function upload(User $actor, string $name = 'scan.pdf', int $kilobytes = 100): TestResponse
    {
        return $this->actingAs($actor)->post(
            "/api/v1/diaries/{$this->diary->id}/school-characteristic/file",
            ['file' => UploadedFile::fake()->create($name, $kilobytes, 'application/pdf')],
            ['Accept' => 'application/json'],
        );
    }

    public function test_school_representative_saves_and_reads_the_text(): void
    {
        $this->actingAs($this->external)
            ->patchJson("/api/v1/diaries/{$this->diary->id}/school-characteristic", [
                'school_characteristic' => 'Характеристика школы.',
            ])
            ->assertOk()
            ->assertJsonPath('data.school_characteristic', 'Характеристика школы.')
            ->assertJsonPath('data.school_characteristic_file', null)
            ->assertJsonPath('data.can_manage_school_characteristic', true)
            ->assertJsonPath('data.all_weeks_checked', true);

        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.school_characteristic_updated']);

        $this->actingAs($this->student)
            ->getJson("/api/v1/diaries/{$this->diary->id}")
            ->assertOk()
            ->assertJsonPath('data.school_characteristic', 'Характеристика школы.')
            ->assertJsonPath('data.can_manage_school_characteristic', false);
    }

    public function test_staff_with_manage_can_save_the_text(): void
    {
        $manager = $this->userWithPermissions(
            ['diaries.view', 'diaries.manage'],
            ['department_id' => $this->departmentId],
        );

        $this->actingAs($manager)
            ->patchJson("/api/v1/diaries/{$this->diary->id}/school-characteristic", [
                'school_characteristic' => 'Заполнил сотрудник.',
            ])
            ->assertOk()
            ->assertJsonPath('data.school_characteristic', 'Заполнил сотрудник.');
    }

    public function test_student_and_non_school_users_cannot_save_the_text(): void
    {
        $otherExternal = $this->userWithRole('external_reviewer');
        $staff = $this->userWithRole('department_staff', ['department_id' => $this->departmentId]);

        foreach ([$this->student, $otherExternal, $staff] as $actor) {
            $this->actingAs($actor)
                ->patchJson("/api/v1/diaries/{$this->diary->id}/school-characteristic", [
                    'school_characteristic' => 'Нельзя',
                ])
                ->assertForbidden();
        }
    }

    public function test_institution_mismatch_blocks_text_and_upload(): void
    {
        $otherInstitution = Institution::factory()->create();

        $this->external->forceFill(['institution_id' => $otherInstitution->id])->save();

        $this->actingAs($this->external)
            ->patchJson("/api/v1/diaries/{$this->diary->id}/school-characteristic", [
                'school_characteristic' => 'Нельзя',
            ])
            ->assertForbidden();

        $this->upload($this->external)->assertForbidden();

        $this->external->forceFill(['institution_id' => null])->save();

        $this->actingAs($this->external)
            ->patchJson("/api/v1/diaries/{$this->diary->id}/school-characteristic", [
                'school_characteristic' => 'Можно',
            ])
            ->assertOk();
    }

    public function test_upload_download_and_delete_the_scan(): void
    {
        $this->upload($this->external)
            ->assertOk()
            ->assertJsonPath('data.school_characteristic_file.file_name', 'characteristic.pdf')
            ->assertJsonPath('data.can_manage_school_characteristic', true);

        $path = $this->diary->refresh()->school_characteristic_path;

        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.school_characteristic_uploaded']);

        $this->actingAs($this->student)
            ->get("/api/v1/diaries/{$this->diary->id}/school-characteristic/file")
            ->assertOk()
            ->assertDownload('characteristic.pdf');

        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.school_characteristic_downloaded']);

        $this->actingAs($this->external)
            ->deleteJson("/api/v1/diaries/{$this->diary->id}/school-characteristic/file")
            ->assertOk()
            ->assertJsonPath('data.school_characteristic_file', null);

        $this->assertNull($this->diary->refresh()->school_characteristic_path);
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.school_characteristic_deleted']);
    }

    public function test_replacing_the_scan_deletes_the_old_file(): void
    {
        $this->upload($this->external)->assertOk();
        $oldPath = $this->diary->refresh()->school_characteristic_path;

        Storage::disk('local')->assertExists($oldPath);

        $this->upload($this->external, 'second.pdf')->assertOk();
        $newPath = $this->diary->refresh()->school_characteristic_path;

        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);
    }

    public function test_published_diary_locks_writes_but_not_download(): void
    {
        $this->upload($this->external)->assertOk();
        $path = $this->diary->refresh()->school_characteristic_path;

        $this->diary->update(['final_grade' => 85]);

        $this->actingAs($this->external)
            ->patchJson("/api/v1/diaries/{$this->diary->id}/school-characteristic", [
                'school_characteristic' => 'Поздно',
            ])
            ->assertForbidden();

        $this->upload($this->external)->assertForbidden();

        $this->actingAs($this->external)
            ->deleteJson("/api/v1/diaries/{$this->diary->id}/school-characteristic/file")
            ->assertForbidden();

        $this->actingAs($this->student)
            ->get("/api/v1/diaries/{$this->diary->id}/school-characteristic/file")
            ->assertOk();

        $this->assertDatabaseHas('diaries', [
            'id' => $this->diary->id,
            'school_characteristic_path' => $path,
        ]);
    }

    public function test_foreign_student_cannot_download_the_scan(): void
    {
        $this->upload($this->external)->assertOk();
        $stranger = $this->userWithRole('student');

        $this->actingAs($stranger)
            ->get("/api/v1/diaries/{$this->diary->id}/school-characteristic/file")
            ->assertForbidden();

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'diary.school_characteristic_downloaded',
            'user_id' => $stranger->id,
        ]);
    }

    public function test_text_and_file_limits_are_enforced(): void
    {
        $this->actingAs($this->external)
            ->patchJson("/api/v1/diaries/{$this->diary->id}/school-characteristic", [
                'school_characteristic' => str_repeat('а', 5001),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('school_characteristic');

        $this->actingAs($this->external)
            ->post(
                "/api/v1/diaries/{$this->diary->id}/school-characteristic/file",
                ['file' => UploadedFile::fake()->create('virus.exe', 5, 'application/x-msdownload')],
                ['Accept' => 'application/json'],
            )
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->upload($this->external, 'big.pdf', 10241)
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');
    }

    public function test_deleting_the_diary_removes_the_scan(): void
    {
        $this->upload($this->external)->assertOk();
        $path = $this->diary->refresh()->school_characteristic_path;

        $this->diary->delete();

        Storage::disk('local')->assertMissing($path);
    }
}
