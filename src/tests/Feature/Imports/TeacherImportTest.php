<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use App\Enums\ImportBatchStatus;
use App\Enums\UserStatus;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\ImportBatch;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsSpreadsheets;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class TeacherImportTest extends TestCase
{
    use BuildsSpreadsheets;
    use CreatesUsers;
    use RefreshDatabase;

    private Department $department;

    private Faculty $faculty;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');

        $this->faculty = Faculty::factory()->create(['name_ru' => 'Факультет ИТ']);
        $this->department = Department::factory()->create([
            'faculty_id' => $this->faculty->id,
            'name_ru' => 'Кафедра ИТ',
        ]);
    }

    /**
     * @return list<list<string>>
     */
    private function rows(): array
    {
        return [
            ['ИИН', 'Фамилия', 'Имя', 'Отчество', 'Кафедра', 'Должность', 'Ученая степень'],
            ['880101300123', 'Смирнов', 'Алексей', 'Петрович', 'Кафедра ИТ', 'Доцент', 'к.т.н.'],
            ['880101300124', 'Орлова', 'Мария', '', 'Неизвестная кафедра', 'Старший преподаватель', ''],
        ];
    }

    public function test_preview_reports_unknown_department(): void
    {
        $response = $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/teachers', ['file' => $this->spreadsheet($this->rows(), 'teachers.xlsx')], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.type', 'teachers')
            ->assertJsonPath('data.counts.created', 1)
            ->assertJsonPath('data.counts.errors', 1);

        $this->assertStringContainsString('не найдена', $response->json('data.rows.1.errors.0'));
    }

    public function test_commit_creates_teachers_with_department_and_position(): void
    {
        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/teachers', ['file' => $this->spreadsheet($this->rows(), 'teachers.xlsx')], [
                'Accept' => 'application/json',
            ])
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.counts.created', 1);

        $teacher = User::query()->where('iin', '880101300123')->firstOrFail();

        $this->assertSame('teacher', $teacher->getRoleNames()->first());
        $this->assertSame($this->department->id, $teacher->department_id);
        $this->assertSame(UserStatus::Active, $teacher->status);
        $this->assertTrue((bool) $teacher->must_change_password);
        $this->assertSame('Доцент', $teacher->position);
        $this->assertSame('к.т.н.', $teacher->degree);
        $this->assertNull($teacher->academic_title);
    }

    public function test_commit_stores_academic_title_and_reimport_clears_blank_cells(): void
    {
        $admin = $this->userWithRole('admin');

        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Кафедра', 'Должность', 'Ученая степень', 'Ученое звание'],
            ['880101300777', 'Ахметов', 'Данияр', 'Кафедра ИТ', 'Профессор', 'Доктор наук', 'Профессор'],
        ];

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/teachers', ['file' => $this->spreadsheet($rows, 'teachers.xlsx')], [
                'Accept' => 'application/json',
            ])
            ->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/imports/{$batchId}/commit")->assertOk();

        $teacher = User::query()->where('iin', '880101300777')->firstOrFail();
        $this->assertSame('Профессор', $teacher->position);
        $this->assertSame('Доктор наук', $teacher->degree);
        $this->assertSame('Профессор', $teacher->academic_title);

        $this->actingAs($admin)
            ->getJson('/api/v1/users?filter[role]=teacher&q=880101300777')
            ->assertOk()
            ->assertJsonPath('data.0.degree', 'Доктор наук')
            ->assertJsonPath('data.0.position', 'Профессор')
            ->assertJsonPath('data.0.academic_title', 'Профессор');

        // A present but blank column is authoritative and clears the value.
        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Кафедра', 'Должность', 'Ученая степень'],
            ['880101300777', 'Ахметов', 'Данияр', 'Кафедра ИТ', '', ''],
        ];

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/teachers', ['file' => $this->spreadsheet($rows, 'teachers.xlsx')], [
                'Accept' => 'application/json',
            ])
            ->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/imports/{$batchId}/commit")->assertOk();

        $teacher->refresh();
        $this->assertNull($teacher->position);
        $this->assertNull($teacher->degree);
        // The column is absent in the second file, so the old value survives.
        $this->assertSame('Профессор', $teacher->academic_title);
    }

    public function test_student_import_does_not_touch_supervisor_fields(): void
    {
        $student = $this->userWithRole('student');
        $student->forceFill([
            'iin' => '880101300888',
            'last_name' => 'Старый',
            'position' => 'Доцент',
            'degree' => 'Кандидат наук',
        ])->save();

        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Группа', 'Курс'],
            ['880101300888', 'Новый', 'Студент', '', '2'],
        ];

        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows, 'students.xlsx')], [
                'Accept' => 'application/json',
            ])
            ->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/imports/{$batchId}/commit")->assertOk();

        $student->refresh();
        $this->assertSame('Новый', $student->last_name);
        $this->assertSame('Доцент', $student->position);
        $this->assertSame('Кандидат наук', $student->degree);
    }

    public function test_teachers_are_not_assigned_groups(): void
    {
        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Группа', 'Кафедра'],
            ['880101300555', 'Ким', 'Игорь', 'ПИ-21-1', 'Кафедра ИТ'],
        ];

        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/teachers', ['file' => $this->spreadsheet($rows, 'teachers.xlsx')], [
                'Accept' => 'application/json',
            ])
            ->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/imports/{$batchId}/commit")->assertOk();

        $this->assertNull(User::query()->where('iin', '880101300555')->firstOrFail()->group_id);
    }

    public function test_reimport_updates_an_existing_teacher_without_touching_role_or_password(): void
    {
        $existing = $this->userWithRole('teacher');
        $existing->forceFill([
            'iin' => '880101300123',
            'last_name' => 'Старый',
            'password' => bcrypt('keep-me'),
        ])->save();

        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Кафедра'],
            ['880101300123', 'Смирнов', 'Алексей', 'Кафедра ИТ'],
        ];

        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/teachers', ['file' => $this->spreadsheet($rows, 'teachers.xlsx')], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rows.0.action', 'update')
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.counts.updated', 1);

        $existing->refresh();

        $this->assertSame('Смирнов', $existing->last_name);
        $this->assertSame($this->department->id, $existing->department_id);
        $this->assertTrue($existing->hasRole('teacher'));
        $this->assertNotNull($existing->password);
    }

    public function test_student_iin_in_teacher_file_is_a_role_conflict_and_profile_is_untouched(): void
    {
        $student = $this->userWithRole('student');
        $student->forceFill([
            'iin' => '880101300123',
            'last_name' => 'Студент',
            'email' => 'student@example.com',
        ])->save();

        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Кафедра'],
            ['880101300123', 'Смирнов', 'Алексей', 'Кафедра ИТ'],
            ['880101300124', 'Орлова', 'Мария', 'Кафедра ИТ'],
        ];

        $admin = $this->userWithRole('admin');

        $response = $this->actingAs($admin)
            ->post('/api/v1/imports/teachers', ['file' => $this->spreadsheet($rows, 'teachers.xlsx')], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rows.0.action', 'error')
            ->assertJsonPath('data.rows.0.reason', 'role_conflict')
            ->assertJsonPath('data.counts.errors', 1)
            ->assertJsonPath('data.counts.created', 1);

        $this->assertStringContainsString('роль', (string) $response->json('data.rows.0.errors.0'));

        $batchId = $response->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.counts.created', 1)
            ->assertJsonPath('data.counts.errors', 1);

        $student->refresh();

        $this->assertSame('Студент', $student->last_name);
        $this->assertSame('student@example.com', $student->email);
        $this->assertNull($student->department_id);
        $this->assertTrue($student->hasRole('student'));
    }

    public function test_teacher_reference_lookup_uses_kazakh_and_english_names(): void
    {
        $this->faculty->update([
            'name_kk' => 'ИТ факультеті',
            'name_en' => 'IT Faculty',
        ]);
        $this->department->update([
            'name_kk' => 'ИТ кафедрасы',
            'name_en' => 'IT Department',
        ]);

        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Факультет', 'Кафедра'],
            ['880101300130', 'Ким', 'Анна', 'it faculty', 'IT DEPARTMENT'],
            ['880101300131', 'Ахметов', 'Али', 'ИТ ФАКУЛЬТЕТІ', 'ит кафедрасы'],
        ];

        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/teachers', ['file' => $this->spreadsheet($rows, 'teachers.xlsx')], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.counts.created', 2)
            ->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/imports/{$batchId}/commit")->assertOk();

        foreach (['880101300130', '880101300131'] as $iin) {
            $teacher = User::query()->where('iin', $iin)->firstOrFail();

            $this->assertSame($this->faculty->id, $teacher->faculty_id);
            $this->assertSame($this->department->id, $teacher->department_id);
        }
    }

    public function test_commit_rechecks_role_when_a_student_appears_after_preview(): void
    {
        $admin = $this->userWithRole('admin');

        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Кафедра'],
            ['880101300132', 'Новый', 'Преподаватель', 'Кафедра ИТ'],
        ];

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/teachers', ['file' => $this->spreadsheet($rows, 'teachers.xlsx')], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rows.0.action', 'create')
            ->json('data.id');

        $student = $this->userWithRole('student');
        $student->forceFill([
            'iin' => '880101300132',
            'last_name' => 'Студент',
            'email' => 'student@example.com',
        ])->save();

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.counts.created', 0)
            ->assertJsonPath('data.counts.errors', 1);

        $student->refresh();

        $this->assertSame('Студент', $student->last_name);
        $this->assertSame('student@example.com', $student->email);
        $this->assertTrue($student->hasRole('student'));

        $batch = ImportBatch::query()->findOrFail($batchId);

        // The commit keeps totals only: row-level IIN/name/email are cleared.
        $this->assertSame(ImportBatchStatus::Committed, $batch->status);
        $this->assertNull($batch->rows);
        $this->assertSame(0, $batch->counts['created']);
        $this->assertSame(1, $batch->counts['errors']);
    }
}
