<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\ImportBatch;
use App\Models\Program;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsSpreadsheets;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use BuildsSpreadsheets;
    use CreatesUsers;
    use RefreshDatabase;

    private Group $group;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');

        $faculty = Faculty::factory()->create(['name_ru' => 'Факультет ИТ']);
        $program = Program::factory()->create(['department_id' => Department::factory()->create([
            'faculty_id' => $faculty->id,
            'name_ru' => 'Кафедра ИТ',
        ])->id]);
        $this->group = Group::factory()->create([
            'program_id' => $program->id,
            'code' => 'ПИ-21-1',
        ]);
    }

    /**
     * @return list<list<string>>
     */
    private function rows(): array
    {
        return [
            ['ИИН', 'Фамилия', 'Имя', 'Отчество', 'Телефон', 'Группа', 'Кафедра', 'Факультет'],
            ['990101300123', 'Иванов', 'Иван', 'Иванович', '+77011234567', 'ПИ-21-1', 'Кафедра ИТ', 'Факультет ИТ'],
            ['990101300124', 'Петрова', 'Анна', '', '', 'ПИ-21-1', '', ''],
            ['123', 'Без', 'Иина', '', '', '', '', ''],
        ];
    }

    public function test_preview_parses_rows_and_counts_actions(): void
    {
        $response = $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        $response
            ->assertJsonPath('data.type', 'students')
            ->assertJsonPath('data.status', 'previewed')
            ->assertJsonPath('data.counts.created', 2)
            ->assertJsonPath('data.counts.errors', 1);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_commit_creates_students_with_role_and_group(): void
    {
        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', 'committed')
            ->assertJsonPath('data.counts.created', 2)
            ->assertJsonPath('data.counts.errors', 1);

        $student = User::query()->where('iin', '990101300123')->firstOrFail();

        $this->assertSame('pending', $student->status);
        $this->assertSame($this->group->id, $student->group_id);
        $this->assertSame('Иванов Иван Иванович', $student->full_name);
        $this->assertTrue($student->hasRole('student'));
        $this->assertNull($student->password);
    }

    public function test_commit_removes_the_preview_file(): void
    {
        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->json('data.id');

        /** @var ImportBatch $batch */
        $batch = ImportBatch::query()->findOrFail($batchId);
        $path = $batch->file_path;

        $this->assertNotNull($path);
        Storage::disk('local')->assertExists($path);

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk();

        $batch->refresh();

        $this->assertNull($batch->file_path);
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'import.committed',
        ]);
    }

    public function test_reimport_updates_profile_without_touching_role_or_password(): void
    {
        $admin = $this->userWithRole('admin');

        $existing = $this->userWithRole('student');
        $existing->forceFill(['iin' => '990101300123', 'last_name' => 'Старый'])->save();
        $existing->forceFill(['password' => bcrypt('keep-me')])->save();

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.counts.updated', 1)
            ->assertJsonPath('data.counts.created', 1);

        $existing->refresh();

        $this->assertSame('Иванов', $existing->last_name);
        $this->assertTrue($existing->hasRole('student'));
        $this->assertNotNull($existing->password);
    }

    public function test_unknown_group_code_is_reported_per_row(): void
    {
        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Группа'],
            ['990101300999', 'Сидоров', 'Олег', 'НЕТ-ТАКОЙ'],
        ];

        $response = $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        $this->assertSame('error', $response->json('data.rows.0.action'));
        $this->assertStringContainsString('не найдена', $response->json('data.rows.0.errors.0'));
    }

    public function test_duplicate_iin_inside_file_is_reported(): void
    {
        $rows = [
            ['ИИН', 'Фамилия', 'Имя'],
            ['990101300123', 'Иванов', 'Иван'],
            ['990101300123', 'Иванов', 'Иван'],
        ];

        $response = $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        $this->assertSame('create', $response->json('data.rows.0.action'));
        $this->assertSame('error', $response->json('data.rows.1.action'));
        $this->assertStringContainsString('повторяется', $response->json('data.rows.1.errors.0'));
    }

    public function test_missing_required_columns_are_rejected(): void
    {
        $rows = [['ИИН', 'Телефон'], ['990101300123', '+77011234567']];

        $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'import_failed');
    }

    public function test_csv_files_are_supported(): void
    {
        $rows = [
            ['ИИН', 'Фамилия', 'Имя'],
            ['990101300777', 'Ким', 'Ольга'],
        ];

        $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->csv($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.counts.created', 1);
    }

    public function test_kazakh_iin_header_is_accepted(): void
    {
        $rows = [
            ['ЖСН', 'Тегі', 'Аты'],
            ['990101300778', 'Ахметов', 'Али'],
        ];

        $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.counts.created', 1)
            ->assertJsonPath('data.counts.errors', 0);
    }

    public function test_committed_batch_cannot_be_reapplied(): void
    {
        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->json('data.id');

        $this->actingAs($admin)->postJson("/api/v1/imports/{$batchId}/commit")->assertOk();

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertStatus(409)
            ->assertJsonPath('code', 'import_commit_failed');
    }

    public function test_students_cannot_import(): void
    {
        $this->actingAs($this->userWithRole('student'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertForbidden();
    }

    public function test_admin_can_import(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertCreated();
    }

    public function test_batch_list_is_paginated(): void
    {
        ImportBatch::query()->create([
            'type' => 'students',
            'file_name' => 'a.xlsx',
            'status' => 'previewed',
            'rows' => [],
            'counts' => ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0],
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson('/api/v1/imports')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
