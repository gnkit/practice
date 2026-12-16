<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use App\Enums\ImportBatchStatus;
use App\Enums\UserStatus;
use App\Jobs\ProcessImportJob;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\ImportBatch;
use App\Models\Program;
use App\Models\ProgramGroup;
use App\Models\User;
use App\Services\Imports\UserImportService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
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

    public function test_preview_stores_rows_with_unescaped_unicode_matching_the_size_guard(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        /** @var ImportBatch $batch */
        $batch = ImportBatch::query()->latest('id')->firstOrFail();

        $raw = (string) DB::table('import_batches')->where('id', $batch->id)->value('rows');

        $this->assertStringContainsString('Иванов', $raw);
        $this->assertStringNotContainsString('\u0418', $raw);

        $this->actingAs($this->userWithRole('admin'))
            ->getJson("/api/v1/imports/{$batch->id}")
            ->assertOk()
            ->assertJsonPath('data.rows.0.data.last_name', 'Иванов');
    }

    public function test_only_the_first_visible_sheet_is_imported(): void
    {
        $wideSecondSheet = [
            array_map(static fn (int $index): string => 'Колонка '.$index, range(1, 70)),
            array_fill(0, 70, 'служебное значение'),
        ];

        $file = $this->multiSheetSpreadsheet([
            'Студенты' => $this->rows(),
            'Служебный лист' => $wideSecondSheet,
        ]);

        $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $file], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.counts.created', 2)
            ->assertJsonPath('data.counts.errors', 1);

        $this->assertDatabaseMissing('users', ['iin' => '990101300999']);
    }

    public function test_upload_over_the_configured_size_is_rejected(): void
    {
        config(['imports.max_upload_kb' => 1]);

        $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('import_batches', 0);
    }

    public function test_too_many_columns_are_rejected_before_materialising(): void
    {
        config(['imports.max_columns' => 3]);

        $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'import_failed');

        /** @var ImportBatch $batch */
        $batch = ImportBatch::query()->latest('id')->firstOrFail();

        $this->assertSame(ImportBatchStatus::Failed, $batch->status);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_preview_payload_over_the_limit_is_rejected_and_the_file_removed(): void
    {
        config(['imports.max_payload_bytes' => 10]);

        $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'import_failed');

        /** @var ImportBatch $batch */
        $batch = ImportBatch::query()->latest('id')->firstOrFail();

        $this->assertSame(ImportBatchStatus::Failed, $batch->status);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    public function test_a_second_import_waiting_for_the_lock_is_queued(): void
    {
        $lock = Cache::lock('imports:process', 600);
        $this->assertTrue($lock->get());

        try {
            $this->actingAs($this->userWithRole('admin'))
                ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                    'Accept' => 'application/json',
                ])
                ->assertStatus(202)
                ->assertJsonPath('data.status', 'queued');
        } finally {
            $lock->release();
        }

        /** @var ImportBatch $batch */
        $batch = ImportBatch::query()->latest('id')->firstOrFail();

        $this->assertSame(ImportBatchStatus::Queued, $batch->status);
    }

    public function test_oversized_unpacked_archive_is_rejected_before_parsing(): void
    {
        config(['imports.max_unpacked_bytes' => 100]);

        $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'import_failed');

        /** @var ImportBatch $batch */
        $batch = ImportBatch::query()->latest('id')->firstOrFail();

        $this->assertSame(ImportBatchStatus::Failed, $batch->status);
    }

    public function test_too_many_rows_are_rejected_before_materialising(): void
    {
        config(['imports.max_rows' => 2]);

        $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'import_failed');

        /** @var ImportBatch $batch */
        $batch = ImportBatch::query()->latest('id')->firstOrFail();

        $this->assertSame(ImportBatchStatus::Failed, $batch->status);
    }

    public function test_failed_chunk_marks_the_batch_failed_and_retry_does_not_duplicate(): void
    {
        $admin = $this->userWithRole('admin');
        $badIin = '990101399999';
        $fail = true;

        User::creating(static function (User $user) use (&$fail, $badIin): void {
            if ($fail && $user->iin === $badIin) {
                throw new \RuntimeException('simulated chunk failure');
            }
        });

        $rows = [['ИИН', 'Фамилия', 'Имя']];

        for ($index = 1; $index <= 500; $index++) {
            $rows[] = ['9901013'.str_pad((string) $index, 5, '0', STR_PAD_LEFT), 'Студент', (string) $index];
        }

        $rows[] = [$badIin, 'Плохой', 'Студент'];

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->json('data.id');

        $failed = $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertStatus(409)
            ->assertJsonPath('message', __('messages.imports.commit_failed'));

        $this->assertStringNotContainsString(
            'simulated chunk failure',
            (string) $failed->getContent(),
        );

        $batch = ImportBatch::query()->findOrFail($batchId);

        $this->assertSame(ImportBatchStatus::Failed, $batch->status);
        $this->assertSame(__('messages.imports.commit_failed'), $batch->error);
        $this->assertSame(500, $batch->counts['created']);
        $this->assertSame(501, User::query()->where('status', 'active')->count());

        $fail = false;

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', 'committed');

        $this->assertSame(502, User::query()->where('status', 'active')->count());
        $this->assertSame(1, User::query()->where('iin', '990101300001')->count());
    }

    public function test_failed_job_stores_only_a_generic_error(): void
    {
        $admin = $this->userWithRole('admin');
        $batch = ImportBatch::query()->create([
            'type' => 'students',
            'file_name' => 'students.xlsx',
            'file_path' => 'imports/students.xlsx',
            'status' => ImportBatchStatus::Processing,
            'created_by' => $admin->id,
        ]);

        (new ProcessImportJob($batch->id, $admin->id, 'commit'))
            ->failed(new \RuntimeException('SQLSTATE[42S02]: Base table or view not found'));

        $batch->refresh();

        $this->assertSame(ImportBatchStatus::Failed, $batch->status);
        $this->assertSame(__('messages.imports.commit_failed'), $batch->error);
        $this->assertStringNotContainsString('SQLSTATE', (string) $batch->error);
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

        $this->assertSame(UserStatus::Active, $student->status);
        $this->assertTrue((bool) $student->must_change_password);
        $this->assertSame($this->group->id, $student->group_id);
        $this->assertSame('Иванов Иван Иванович', $student->full_name);
        $this->assertTrue($student->hasRole('student'));
        $this->assertNotNull($student->password);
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

    public function test_committed_batch_is_idempotent_on_reapply(): void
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
            ->assertOk()
            ->assertJsonPath('data.status', 'committed')
            ->assertJsonPath('data.rows', null);
    }

    public function test_stale_processing_batch_can_be_committed_again(): void
    {
        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->json('data.id');

        ImportBatch::query()->whereKey($batchId)->update([
            'status' => 'processing',
            'updated_at' => now()->subMinutes(16),
        ]);

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.status', 'committed');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'import.commit_recovered',
            'entity_id' => $batchId,
        ]);
    }

    public function test_commit_is_rejected_for_a_queued_batch(): void
    {
        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->json('data.id');

        Queue::fake();
        ImportBatch::query()->whereKey($batchId)->update(['status' => 'queued']);

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertStatus(409)
            ->assertJsonPath('code', 'import_commit_failed')
            ->assertJsonPath('message', __('messages.imports.commit_not_ready'));

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('import_batches', ['id' => $batchId, 'status' => 'queued']);
    }

    public function test_commit_is_rejected_for_a_failed_preview_batch(): void
    {
        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->json('data.id');

        Queue::fake();
        ImportBatch::query()->whereKey($batchId)->update([
            'status' => 'failed',
            'rows' => null,
            'preview_hash' => null,
            'error' => 'parse failed',
        ]);

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertStatus(409)
            ->assertJsonPath('code', 'import_commit_failed')
            ->assertJsonPath('message', __('messages.imports.commit_not_ready'));

        Queue::assertNothingPushed();
        $this->assertDatabaseHas('import_batches', [
            'id' => $batchId,
            'status' => 'failed',
            'error' => 'parse failed',
        ]);
    }

    public function test_import_service_rechecks_the_batch_status_under_lock(): void
    {
        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->json('data.id');

        ImportBatch::query()->whereKey($batchId)->update(['status' => 'queued']);
        $batch = ImportBatch::query()->findOrFail($batchId);

        try {
            app(UserImportService::class)->commit($batch, $admin);
            $this->fail('Expected the service to reject a queued batch.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(__('messages.imports.commit_not_ready'), $exception->getMessage());
        }

        $this->assertDatabaseHas('import_batches', ['id' => $batchId, 'status' => 'queued']);
    }

    public function test_fresh_processing_batch_is_rejected(): void
    {
        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->json('data.id');

        ImportBatch::query()->whereKey($batchId)->update([
            'status' => 'processing',
            'updated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertStatus(409)
            ->assertJsonPath('code', 'import_commit_failed');

        $this->assertDatabaseHas('import_batches', [
            'id' => $batchId,
            'status' => 'processing',
        ]);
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

    public function test_existing_user_with_another_role_is_a_row_error_and_is_not_updated(): void
    {
        $teacher = $this->userWithRole('teacher');
        $teacher->forceFill([
            'iin' => '990101300123',
            'last_name' => 'Учитель',
            'email' => 'teacher@example.com',
        ])->save();

        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Email', 'Факультет'],
            ['990101300123', 'Новый', 'Студент', 'new@example.com', 'Факультет ИТ'],
            ['990101300125', 'Новый', 'Студент', '', ''],
        ];

        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rows.0.action', 'error')
            ->assertJsonPath('data.rows.0.reason', 'role_conflict')
            ->assertJsonPath('data.counts.errors', 1)
            ->assertJsonPath('data.counts.created', 1)
            ->json('data.id');

        $this->assertStringContainsString('роль', (string) $this->getJson("/api/v1/imports/{$batchId}")->json('data.rows.0.errors.0'));

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.counts.created', 1)
            ->assertJsonPath('data.counts.errors', 1);

        $teacher->refresh();

        $this->assertSame('Учитель', $teacher->last_name);
        $this->assertSame('teacher@example.com', $teacher->email);
        $this->assertNull($teacher->faculty_id);
        $this->assertTrue($teacher->hasRole('teacher'));
    }

    public function test_reference_lookup_uses_kazakh_and_english_names(): void
    {
        $faculty = Faculty::factory()->create([
            'name_ru' => 'Факультет КК',
            'name_kk' => 'Қазақ атауы',
            'name_en' => 'Kazakh Name Faculty',
        ]);
        $department = Department::factory()->create([
            'faculty_id' => $faculty->id,
            'name_ru' => 'Кафедра ЕН',
            'name_kk' => 'Қазақ кафедрасы',
            'name_en' => 'English Department',
        ]);
        $programGroup = ProgramGroup::factory()->create([
            'code' => 'B777',
            'name_ru' => 'Группа программ',
            'name_kk' => 'Бағдарламалар тобы',
            'name_en' => 'Programme Group EN',
        ]);
        $program = Program::factory()->create([
            'department_id' => $department->id,
            'program_group_id' => $programGroup->id,
            'code' => '6B77777',
            'name_ru' => 'Программа',
            'name_kk' => 'Бағдарлама',
            'name_en' => 'Programme EN',
        ]);
        $group = Group::factory()->create([
            'program_id' => $program->id,
            'code' => 'GR-777',
            'name_ru' => 'Группа 777',
            'name_kk' => 'Топ 777',
            'name_en' => 'Group EN',
        ]);

        $rows = [
            [
                'ИИН',
                'Фамилия',
                'Имя',
                'Группа',
                'Кафедра',
                'Факультет',
                'Специализация/Образовательная программа',
                'Специальность/Группа образовательных программ',
            ],
            [
                '990101300126',
                'Әлиев',
                'Али',
                'GROUP EN',
                'english department',
                'ҚАЗАҚ АТАУЫ',
                'programme en',
                'programme group en',
            ],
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

        $student = User::query()->where('iin', '990101300126')->firstOrFail();

        $this->assertSame($faculty->id, $student->faculty_id);
        $this->assertSame($department->id, $student->department_id);
        $this->assertSame($program->id, $student->program_id);
        $this->assertSame($programGroup->id, $student->program_group_id);
        $this->assertSame($group->id, $student->group_id);
    }

    public function test_ambiguous_reference_name_is_a_row_error(): void
    {
        Faculty::factory()->create(['name_ru' => 'Факультет А', 'name_kk' => 'Ортақ атау']);
        Faculty::factory()->create(['name_ru' => 'Факультет Б', 'name_kk' => 'Ортақ атау']);

        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Факультет'],
            ['990101300127', 'Болатов', 'Ержан', 'Ортақ атау'],
        ];

        $response = $this->actingAs($this->userWithRole('admin'))
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated();

        $this->assertSame('error', $response->json('data.rows.0.action'));
        $this->assertStringContainsString('нескольк', (string) $response->json('data.rows.0.errors.0'));
    }

    public function test_commit_rechecks_role_when_the_user_appears_after_preview(): void
    {
        $admin = $this->userWithRole('admin');

        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Email'],
            ['990101300128', 'Новый', 'Студент', 'new@example.com'],
        ];

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rows.0.action', 'create')
            ->json('data.id');

        $teacher = $this->userWithRole('teacher');
        $teacher->forceFill([
            'iin' => '990101300128',
            'last_name' => 'Учитель',
            'email' => 'teacher@example.com',
        ])->save();

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.counts.created', 0)
            ->assertJsonPath('data.counts.errors', 1);

        $teacher->refresh();

        $this->assertSame('Учитель', $teacher->last_name);
        $this->assertSame('teacher@example.com', $teacher->email);
        $this->assertTrue($teacher->hasRole('teacher'));

        $batch = ImportBatch::query()->findOrFail($batchId);

        // The commit keeps totals only: row-level IIN/name/email are cleared.
        $this->assertSame(ImportBatchStatus::Committed, $batch->status);
        $this->assertNull($batch->rows);
        $this->assertSame(0, $batch->counts['created']);
        $this->assertSame(1, $batch->counts['errors']);
    }

    public function test_duplicate_email_is_a_row_error_and_does_not_roll_back_other_rows(): void
    {
        $existing = $this->userWithRole('teacher');
        $existing->forceFill(['email' => 'taken@example.com'])->save();

        $rows = [
            ['ИИН', 'Фамилия', 'Имя', 'Email'],
            ['990101300129', 'Новый', 'Студент', 'taken@example.com'],
            ['990101300130', 'Второй', 'Студент', 'fresh@example.com'],
        ];

        $admin = $this->userWithRole('admin');

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rows.0.action', 'error')
            ->assertJsonPath('data.rows.1.action', 'create')
            ->json('data.id');

        $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertOk()
            ->assertJsonPath('data.counts.created', 1)
            ->assertJsonPath('data.counts.errors', 1);

        $this->assertSame('taken@example.com', $existing->fresh()->email);
        $this->assertNotNull(User::query()->where('iin', '990101300130')->first());
        $this->assertNull(User::query()->where('iin', '990101300129')->first());
    }

    public function test_stale_preview_is_rejected_without_leaking_pii(): void
    {
        $admin = $this->userWithRole('admin');

        $rows = [
            ['ИИН', 'Фамилия', 'Имя'],
            ['990101300131', 'Новый', 'Студент'],
        ];

        $batchId = $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($rows)], [
                'Accept' => 'application/json',
            ])
            ->assertCreated()
            ->json('data.id');

        $batch = ImportBatch::query()->findOrFail($batchId);
        $tampered = $batch->rows;
        $tampered[0]['data']['last_name'] = 'Подменённый';
        $batch->forceFill(['rows' => $tampered])->save();

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/imports/{$batchId}/commit")
            ->assertStatus(409);

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('990101300131', $body);
        $this->assertStringNotContainsString('SQLSTATE', $body);
        $this->assertSame(ImportBatchStatus::Previewed, $batch->fresh()->status);
    }

    public function test_import_is_queued_and_returns_202_when_the_queue_is_async(): void
    {
        Queue::fake();

        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)
            ->post('/api/v1/imports/students', ['file' => $this->spreadsheet($this->rows())], [
                'Accept' => 'application/json',
            ])
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'queued');

        Queue::assertPushed(ProcessImportJob::class);
    }

    public function test_show_caps_rows_and_the_index_returns_totals_only(): void
    {
        $admin = $this->userWithRole('admin');

        $rows = [];

        for ($line = 1; $line <= 600; $line++) {
            $rows[] = [
                'line' => $line,
                'iin' => (string) (990000000000 + $line),
                'full_name' => 'Студент '.$line,
                'action' => 'create',
                'errors' => [],
            ];
        }

        /** @var ImportBatch $batch */
        $batch = ImportBatch::query()->create([
            'type' => 'students',
            'file_name' => 'large.xlsx',
            'status' => ImportBatchStatus::Previewed,
            'rows' => $rows,
            'counts' => ['created' => 600, 'updated' => 0, 'skipped' => 0, 'errors' => 0],
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->getJson("/api/v1/imports/{$batch->id}")
            ->assertOk()
            ->assertJsonPath('data.rows_total', 600)
            ->assertJsonPath('data.rows_truncated', true)
            ->assertJsonCount(500, 'data.rows');

        $this->actingAs($admin)
            ->getJson('/api/v1/imports')
            ->assertOk()
            ->assertJsonPath('data.0.rows', null);
    }
}
