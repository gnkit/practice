<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\ImportBatch;
use App\Models\Program;
use App\Models\ProgramGroup;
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

    private Program $program;

    private ProgramGroup $programGroup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');

        $faculty = Faculty::factory()->create(['name_ru' => 'Факультет ИТ']);
        $this->programGroup = ProgramGroup::factory()->create([
            'code' => 'B031',
            'name_ru' => 'Педагогика',
        ]);
        $this->program = Program::factory()->create([
            'department_id' => Department::factory()->create([
                'faculty_id' => $faculty->id,
                'name_ru' => 'Кафедра ИТ',
            ])->id,
            'program_group_id' => $this->programGroup->id,
            'code' => '6B02113',
        ]);
        $this->group = Group::factory()->create([
            'program_id' => $this->program->id,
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

    public function test_import_course_program_and_program_group(): void
    {
        $rows = [
            [
                'ИИН',
                'Фамилия',
                'Имя',
                'Специализация/Образовательная программа',
                'Специальность/Группа образовательных программ',
                'Курс',
            ],
            ['990101300888', 'Смагулов', 'Ержан', '(6В02113) Дизайн интерьера', 'B031', '2'],
        ];

        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rows.0.action', 'create')
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk();

        $student = User::query()->where('iin', '990101300888')->firstOrFail();

        $this->assertSame($this->program->id, $student->program_id);
        $this->assertSame($this->programGroup->id, $student->program_group_id);
        $this->assertSame(2, $student->course);
    }

    public function test_program_group_is_derived_from_the_program(): void
    {
        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Специализация/Образовательная программа', 'Курс'],
            ['990101300889', 'Смагулов', 'Ержан', '6B02113', '3'],
        ];

        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk();

        $student = User::query()->where('iin', '990101300889')->firstOrFail();

        $this->assertSame($this->program->id, $student->program_id);
        $this->assertSame($this->programGroup->id, $student->program_group_id);
        $this->assertSame(3, $student->course);
    }

    public function test_reimport_clears_program_group_and_course_when_cells_are_blank(): void
    {
        $otherProgram = Program::factory()->create([
            'department_id' => $this->program->department_id,
            'code' => '6B99998',
            'program_group_id' => null,
        ]);

        $headers = [
            'ИИН',
            'Фамилия',
            'Имя',
            'Специализация/Образовательная программа',
            'Специальность/Группа образовательных программ',
            'Курс',
        ];

        $admin = $this->userWithRole('admin');

        $firstBatch = $this->actingAs($admin)
            ->post('/api/v1/imports/students', [
                'file' => $this->spreadsheet([
                    $headers,
                    ['990101300893', 'Смагулов', 'Ержан', '6B02113', 'B031', '2'],
                ]),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$firstBatch}/commit")
            ->assertOk();

        $student = User::query()->where('iin', '990101300893')->firstOrFail();
        $this->assertSame($this->program->id, $student->program_id);
        $this->assertSame($this->programGroup->id, $student->program_group_id);
        $this->assertSame(2, $student->course);

        $secondBatch = $this->actingAs($admin)
            ->post('/api/v1/imports/students', [
                'file' => $this->spreadsheet([
                    $headers,
                    ['990101300893', 'Смагулов', 'Ержан', $otherProgram->code, '', ''],
                ]),
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.rows.0.action', 'update')
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$secondBatch}/commit")
            ->assertOk();

        $student->refresh();
        $this->assertSame($otherProgram->id, $student->program_id);
        $this->assertNull($student->program_group_id);
        $this->assertNull($student->course);
    }

    public function test_import_without_new_columns_keeps_existing_profile_values(): void
    {
        $admin = $this->userWithRole('admin');

        $firstBatch = $this->actingAs($admin)
            ->post('/api/v1/imports/students', [
                'file' => $this->spreadsheet([
                    ['ИИН', 'Фамилия', 'Имя', 'Специализация/Образовательная программа', 'Курс'],
                    ['990101300894', 'Смагулов', 'Ержан', '6B02113', '2'],
                ]),
            ], ['Accept' => 'application/json'])
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$firstBatch}/commit")
            ->assertOk();

        $secondBatch = $this->actingAs($admin)
            ->post('/api/v1/imports/students', [
                'file' => $this->spreadsheet([
                    ['ИИН', 'Фамилия', 'Имя'],
                    ['990101300894', 'Смагулов', 'Ержан'],
                ]),
            ], ['Accept' => 'application/json'])
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$secondBatch}/commit")
            ->assertOk();

        $student = User::query()->where('iin', '990101300894')->firstOrFail();
        $this->assertSame($this->program->id, $student->program_id);
        $this->assertSame($this->programGroup->id, $student->program_group_id);
        $this->assertSame(2, $student->course);
    }

    public function test_import_supports_english_aliases(): void
    {
        $rows = [
            ['IIN', 'Last Name', 'First Name', 'course', 'program', 'program group'],
            ['990101300895', 'Смагулов', 'Ержан', '4', '6B02113', 'B031'],
        ];

        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rows.0.action', 'create')
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk();

        $student = User::query()->where('iin', '990101300895')->firstOrFail();
        $this->assertSame($this->program->id, $student->program_id);
        $this->assertSame($this->programGroup->id, $student->program_group_id);
        $this->assertSame(4, $student->course);
    }

    public function test_unknown_program_group_code_is_reported_per_row(): void
    {
        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Группа образовательных программ'],
            ['990101300896', 'Смагулов', 'Ержан', 'B999'],
        ];

        $response = $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        $this->assertSame('error', $response->json('data.rows.0.action'));
        $this->assertStringContainsString('не найдена', $response->json('data.rows.0.errors.0'));
    }

    public function test_unknown_program_code_is_reported_per_row(): void
    {
        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Специализация/Образовательная программа'],
            ['990101300890', 'Смагулов', 'Ержан', '6B99999'],
        ];

        $response = $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        $this->assertSame('error', $response->json('data.rows.0.action'));
        $this->assertStringContainsString('не найдена', $response->json('data.rows.0.errors.0'));
    }

    public function test_program_and_program_group_mismatch_is_reported(): void
    {
        ProgramGroup::factory()->create([
            'code' => 'B099',
            'name_ru' => 'Другая группа',
        ]);

        $rows = [
            [
                'ИИН',
                'Фамилия',
                'Имя',
                'Специализация/Образовательная программа',
                'Специальность/Группа образовательных программ',
            ],
            ['990101300891', 'Смагулов', 'Ержан', '6B02113', 'B099'],
        ];

        $response = $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        $this->assertSame('error', $response->json('data.rows.0.action'));
        $this->assertStringContainsString('не согласованы', $response->json('data.rows.0.errors.0'));
    }

    public function test_invalid_course_is_reported_per_row(): void
    {
        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Курс'],
            ['990101300892', 'Смагулов', 'Ержан', '7'],
        ];

        $response = $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        $this->assertSame('error', $response->json('data.rows.0.action'));
        $this->assertStringContainsString('от 1 до 6', $response->json('data.rows.0.errors.0'));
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
