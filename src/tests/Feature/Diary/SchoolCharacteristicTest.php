<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Models\Diary;
use App\Models\Institution;
use App\Models\User;
use App\Services\Diaries\DiarySchoolCharacteristicService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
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

    private function upload(
        User $actor,
        string $name = 'scan.pdf',
        int $kilobytes = 100,
        string $mime = 'application/pdf',
    ): TestResponse {
        return $this->actingAs($actor)->post(
            "/api/v1/diaries/{$this->diary->id}/school-characteristic/file",
            ['file' => UploadedFile::fake()->create($name, $kilobytes, $mime)],
            ['Accept' => 'application/json'],
        );
    }

    public function test_school_representative_uploads_a_scan_and_reads_the_file_flags(): void
    {
        $this->upload($this->external)
            ->assertOk()
            ->assertJsonPath('data.school_characteristic_file.file_name', 'characteristic.pdf')
            ->assertJsonPath('data.can_manage_school_characteristic', true)
            ->assertJsonPath('data.all_weeks_checked', true)
            ->assertJsonMissingPath('data.school_characteristic');

        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.school_characteristic_uploaded']);

        $this->actingAs($this->student)
            ->getJson("/api/v1/diaries/{$this->diary->id}")
            ->assertOk()
            ->assertJsonPath('data.school_characteristic_file.file_name', 'characteristic.pdf')
            ->assertJsonPath('data.can_manage_school_characteristic', false)
            ->assertJsonMissingPath('data.school_characteristic');
    }

    public function test_staff_with_manage_can_upload_the_scan(): void
    {
        $manager = $this->userWithPermissions(
            ['diaries.view', 'diaries.manage'],
            ['department_id' => $this->departmentId],
        );

        $this->upload($manager)
            ->assertOk()
            ->assertJsonPath('data.school_characteristic_file.file_name', 'characteristic.pdf');
    }

    public function test_student_and_non_school_users_cannot_upload_or_delete_the_scan(): void
    {
        $this->upload($this->external)->assertOk();

        $otherExternal = $this->userWithRole('external_reviewer');

        foreach ([$this->student, $otherExternal] as $actor) {
            $this->upload($actor)->assertForbidden();

            $this->actingAs($actor)
                ->deleteJson("/api/v1/diaries/{$this->diary->id}/school-characteristic/file")
                ->assertForbidden();
        }

        $this->assertNotNull($this->diary->refresh()->school_characteristic_path);
    }

    public function test_school_representative_without_diaries_view_cannot_manage_the_scan(): void
    {
        $this->revokeRolePermission($this->external, 'diaries.view');

        $this->upload($this->external)->assertForbidden();
        $this->actingAs($this->external)
            ->deleteJson("/api/v1/diaries/{$this->diary->id}/school-characteristic/file")
            ->assertForbidden();

        $this->assertNull($this->diary->fresh()->school_characteristic_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_institution_mismatch_blocks_upload_and_null_or_matching_allows(): void
    {
        $otherInstitution = Institution::factory()->create();

        $this->external->forceFill(['institution_id' => $otherInstitution->id])->save();

        $this->upload($this->external)->assertForbidden();

        $this->external->forceFill(['institution_id' => $this->institution->id])->save();
        $this->upload($this->external)->assertOk();

        $this->external->forceFill(['institution_id' => null])->save();
        $this->upload($this->external, 'second.png', 100, 'image/png')->assertOk();
    }

    public function test_upload_download_and_delete_the_scan(): void
    {
        $this->upload($this->external)->assertOk();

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
        $this->assertDatabaseMissing('audit_logs', ['action' => 'diary.school_characteristic_updated']);
    }

    public function test_replacing_the_scan_deletes_the_old_file(): void
    {
        $this->upload($this->external)->assertOk();
        $oldPath = $this->diary->refresh()->school_characteristic_path;

        Storage::disk('local')->assertExists($oldPath);

        $this->upload($this->external, 'second.png', 100, 'image/png')->assertOk();
        $newPath = $this->diary->refresh()->school_characteristic_path;

        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($newPath);
    }

    public function test_upload_is_rejected_after_a_concurrent_publication_and_removes_the_new_file(): void
    {
        $stale = Diary::query()->findOrFail($this->diary->id);

        // Another request publishes the diary after it was loaded.
        $this->diary->update(['final_grade' => 85]);

        $file = UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf');

        $this->actingAs($this->external);

        try {
            app(DiarySchoolCharacteristicService::class)->upload($stale, $file, $this->external);
            $this->fail('Ожидалось, что публикация заблокирует загрузку скана.');
        } catch (AuthorizationException) {
            // Expected: the policy is re-checked under the lock.
        }

        $this->assertNull($this->diary->fresh()->school_characteristic_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'diary.school_characteristic_uploaded',
        ]);
    }

    public function test_delete_is_rejected_after_a_concurrent_publication(): void
    {
        $this->upload($this->external)->assertOk();
        $path = $this->diary->refresh()->school_characteristic_path;

        $stale = Diary::query()->findOrFail($this->diary->id);

        // Another request publishes the diary after it was loaded.
        $this->diary->update(['final_grade' => 85]);

        try {
            app(DiarySchoolCharacteristicService::class)->deleteFile($stale, $this->external);
            $this->fail('Ожидалось, что публикация заблокирует удаление скана.');
        } catch (AuthorizationException) {
            // Expected: the policy is re-checked under the lock.
        }

        $this->assertSame($path, $this->diary->fresh()->school_characteristic_path);
        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'diary.school_characteristic_deleted',
        ]);
    }

    public function test_published_diary_locks_upload_and_delete_but_not_download(): void
    {
        $this->upload($this->external)->assertOk();
        $path = $this->diary->refresh()->school_characteristic_path;

        $this->diary->update(['final_grade' => 85]);

        $this->upload($this->external)->assertForbidden();

        $this->actingAs($this->external)
            ->deleteJson("/api/v1/diaries/{$this->diary->id}/school-characteristic/file")
            ->assertForbidden();

        $this->actingAs($this->external)
            ->getJson("/api/v1/diaries/{$this->diary->id}")
            ->assertOk()
            ->assertJsonPath('data.can_manage_school_characteristic', false)
            ->assertJsonPath('data.school_characteristic_file.file_name', 'characteristic.pdf');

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

    public function test_only_pdf_jpg_jpeg_and_png_scans_are_accepted(): void
    {
        $accepted = [
            ['scan.pdf', 'application/pdf'],
            ['scan.jpg', 'image/jpeg'],
            ['scan.jpeg', 'image/jpeg'],
            ['scan.png', 'image/png'],
        ];

        foreach ($accepted as [$name, $mime]) {
            $this->upload($this->external, $name, 100, $mime)->assertOk();
        }

        $rejected = [
            ['scan.doc', 'application/msword'],
            ['scan.xls', 'application/vnd.ms-excel'],
            ['scan.zip', 'application/zip'],
        ];

        foreach ($rejected as [$name, $mime]) {
            $this->upload($this->external, $name, 100, $mime)
                ->assertStatus(422)
                ->assertJsonValidationErrors('file');
        }
    }

    public function test_the_scan_size_limit_is_10_mb(): void
    {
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
