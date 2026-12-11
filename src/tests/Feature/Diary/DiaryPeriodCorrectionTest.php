<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\DiaryWeekStatus;
use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\Institution;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class DiaryPeriodCorrectionTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $tutor;

    private User $student;

    private User $external;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');

        $this->admin = $this->userWithRole('admin');
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->userWithRole('student');
        $this->external = $this->userWithRole('external_reviewer');
        $this->institution = Institution::factory()->create();
    }

    private function diaryFor(string $startsOn = '2026-01-05', string $endsOn = '2026-02-01'): Diary
    {
        return $this->diaryForStudent($this->student, $startsOn, $endsOn);
    }

    private function diaryForStudent(
        User $student,
        string $startsOn = '2026-01-05',
        string $endsOn = '2026-02-01',
    ): Diary {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        $diary = app(DiaryService::class)->createForAssignment(
            $assignment,
            $startsOn,
            $endsOn,
            $this->admin,
        );

        $diary->reviewers()->firstOrCreate(['user_id' => $this->external->id]);

        return $diary->load('weeks');
    }

    /**
     * @param  array<int, array{starts_on: string, ends_on: string}>  $dates
     * @return list<array{id: int, starts_on: string, ends_on: string}>
     */
    private function payload(Diary $diary, array $dates): array
    {
        $weeks = $diary->weeks()->orderBy('number')->get()->values();

        return $weeks->map(static fn ($week, int $index): array => [
            'id' => $week->id,
            'starts_on' => $dates[$index]['starts_on'],
            'ends_on' => $dates[$index]['ends_on'],
        ])->all();
    }

    private function correct(Diary $diary, array $payload, ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $payload,
            ]);
    }

    public function test_admin_correction_moves_dates_and_preserves_statuses_files_and_confirmations(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();
        $first = $weeks[0];
        $second = $weeks[1];
        $third = $weeks[2];

        $reportPath = "diaries/{$diary->id}/weeks/{$first->id}/report/report.pdf";
        Storage::disk('local')->put($reportPath, 'report body');

        $first->update([
            'status' => DiaryWeekStatus::Submitted->value,
            'report_path' => $reportPath,
            'student_comment' => 'Комментарий студента',
        ]);
        $second->update([
            'status' => DiaryWeekStatus::Submitted->value,
            'reviewer_comment' => 'Проверено',
        ]);
        $third->update([
            'status' => DiaryWeekStatus::Submitted->value,
            'submission_open_until' => '2026-03-01',
        ]);
        $third->schoolConfirmations()->create([
            'user_id' => $this->external->id,
            'comment' => 'Замечаний нет',
        ]);

        $payload = $this->payload($diary, [
            ['starts_on' => '2026-01-08', 'ends_on' => '2026-01-14'],
            ['starts_on' => '2026-01-15', 'ends_on' => '2026-01-21'],
            ['starts_on' => '2026-01-22', 'ends_on' => '2026-01-28'],
            ['starts_on' => '2026-01-29', 'ends_on' => '2026-02-04'],
        ]);

        $this->correct($diary, array_reverse($payload))
            ->assertOk()
            ->assertJsonPath('data.starts_on', '2026-01-08')
            ->assertJsonPath('data.ends_on', '2026-02-04')
            ->assertJsonPath('data.weeks.0.starts_on', '2026-01-08')
            ->assertJsonPath('data.weeks.0.ends_on', '2026-01-14')
            ->assertJsonPath('data.weeks.1.starts_on', '2026-01-15')
            ->assertJsonPath('data.weeks.2.starts_on', '2026-01-22')
            ->assertJsonPath('data.weeks.3.ends_on', '2026-02-04');

        $diary->refresh();

        $this->assertSame('2026-01-08', $diary->starts_on->toDateString());
        $this->assertSame('2026-02-04', $diary->ends_on->toDateString());

        $this->assertDatabaseHas('diary_weeks', [
            'id' => $first->id,
            'status' => DiaryWeekStatus::Submitted->value,
            'report_path' => $reportPath,
            'student_comment' => 'Комментарий студента',
            'starts_on' => '2026-01-08',
            'ends_on' => '2026-01-14',
        ]);
        $this->assertDatabaseHas('diary_weeks', [
            'id' => $second->id,
            'status' => DiaryWeekStatus::Submitted->value,
            'reviewer_comment' => 'Проверено',
            'starts_on' => '2026-01-15',
            'ends_on' => '2026-01-21',
        ]);
        $this->assertDatabaseHas('diary_weeks', [
            'id' => $third->id,
            'status' => DiaryWeekStatus::Submitted->value,
            'submission_open_until' => '2026-03-01',
            'starts_on' => '2026-01-22',
            'ends_on' => '2026-01-28',
        ]);
        $this->assertDatabaseHas('diary_week_school_confirmations', [
            'diary_week_id' => $third->id,
            'user_id' => $this->external->id,
            'comment' => 'Замечаний нет',
        ]);
        Storage::disk('local')->assertExists($reportPath);

        $audit = AuditLog::query()
            ->where('action', 'diary.period_corrected')
            ->where('entity_id', $diary->id)
            ->firstOrFail();

        $this->assertArrayNotHasKey('reason', $audit->after);
        $this->assertSame('2026-01-05', $audit->before['weeks'][0]['starts_on']);
        $this->assertSame('2026-01-08', $audit->after['weeks'][0]['starts_on']);
        $this->assertCount(4, $audit->before['weeks']);
        $this->assertCount(4, $audit->after['weeks']);
    }

    public function test_correction_works_without_activity(): void
    {
        $diary = $this->diaryFor();

        $payload = $this->payload($diary, [
            ['starts_on' => '2026-01-06', 'ends_on' => '2026-01-12'],
            ['starts_on' => '2026-01-13', 'ends_on' => '2026-01-19'],
            ['starts_on' => '2026-01-20', 'ends_on' => '2026-01-26'],
            ['starts_on' => '2026-01-27', 'ends_on' => '2026-02-02'],
        ]);

        $this->correct($diary, $payload)->assertOk();

        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.period_corrected']);
    }

    public function test_non_admin_without_the_permission_cannot_correct_the_period(): void
    {
        $department = Department::factory()->create();
        $manager = $this->userWithPermissions(
            ['diaries.view', 'diaries.manage'],
            ['department_id' => $department->id],
        );

        $diary = $this->diaryFor();
        $payload = $this->payload($diary, [
            ['starts_on' => '2026-01-06', 'ends_on' => '2026-01-12'],
            ['starts_on' => '2026-01-13', 'ends_on' => '2026-01-19'],
            ['starts_on' => '2026-01-20', 'ends_on' => '2026-01-26'],
            ['starts_on' => '2026-01-27', 'ends_on' => '2026-02-02'],
        ]);

        $this->correct($diary, $payload, $manager)->assertForbidden();
        $this->correct($diary, $payload, $this->tutor)->assertForbidden();
        $this->correct($diary, $payload, $this->student)->assertForbidden();
    }

    public function test_scoped_dean_corrects_the_period_with_the_default_permission(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($faculty, $department, $group);
        $dean = $this->userWithRole('dean', ['faculty_id' => $faculty->id]);
        $diary = $this->diaryForStudent($student);

        $payload = $this->payload($diary, [
            ['starts_on' => '2026-01-06', 'ends_on' => '2026-01-12'],
            ['starts_on' => '2026-01-13', 'ends_on' => '2026-01-19'],
            ['starts_on' => '2026-01-20', 'ends_on' => '2026-01-26'],
            ['starts_on' => '2026-01-27', 'ends_on' => '2026-02-02'],
        ]);

        $this->correct($diary, $payload, $dean)
            ->assertOk()
            ->assertJsonPath('data.starts_on', '2026-01-06');

        $this->assertDatabaseHas('audit_logs', ['action' => 'diary.period_corrected']);
    }

    public function test_scoped_department_head_corrects_the_period_by_default(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($faculty, $department, $group);
        $head = $this->userWithRole('department_head', ['department_id' => $department->id]);
        $diary = $this->diaryForStudent($student);

        $payload = $this->payload($diary, [
            ['starts_on' => '2026-01-06', 'ends_on' => '2026-01-12'],
            ['starts_on' => '2026-01-13', 'ends_on' => '2026-01-19'],
            ['starts_on' => '2026-01-20', 'ends_on' => '2026-01-26'],
            ['starts_on' => '2026-01-27', 'ends_on' => '2026-02-02'],
        ]);

        $this->correct($diary, $payload, $head)->assertOk();

        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 1,
            'starts_on' => '2026-01-06',
            'ends_on' => '2026-01-12',
        ]);
        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 4,
            'starts_on' => '2026-01-27',
            'ends_on' => '2026-02-02',
        ]);
    }

    public function test_department_staff_corrects_the_period_by_default_and_matrix_can_revoke_it(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($faculty, $department, $group);
        $staff = $this->userWithRole('department_staff', ['department_id' => $department->id]);
        $diary = $this->diaryForStudent($student);

        $payload = $this->payload($diary, [
            ['starts_on' => '2026-01-06', 'ends_on' => '2026-01-12'],
            ['starts_on' => '2026-01-13', 'ends_on' => '2026-01-19'],
            ['starts_on' => '2026-01-20', 'ends_on' => '2026-01-26'],
            ['starts_on' => '2026-01-27', 'ends_on' => '2026-02-02'],
        ]);

        $this->correct($diary, $payload, $staff)->assertOk();

        $this->revokeRolePermission($staff, 'diaries.manage_past_submission');

        $this->correct($diary, $payload, $staff)->assertForbidden();

        $this->grantRolePermission($staff, 'diaries.manage_past_submission');

        $this->correct($diary, $payload, $staff)->assertOk();
    }

    public function test_foreign_scope_cannot_correct_the_period(): void
    {
        [$facultyA] = $this->academicUnit('Факультет А');
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $student = $this->reportStudent($facultyB, $departmentB, $groupB);
        $dean = $this->userWithRole('dean', ['faculty_id' => $facultyA->id]);
        $diary = $this->diaryForStudent($student);

        $payload = $this->payload($diary, [
            ['starts_on' => '2026-01-06', 'ends_on' => '2026-01-12'],
            ['starts_on' => '2026-01-13', 'ends_on' => '2026-01-19'],
            ['starts_on' => '2026-01-20', 'ends_on' => '2026-01-26'],
            ['starts_on' => '2026-01-27', 'ends_on' => '2026-02-02'],
        ]);

        $this->correct($diary, $payload, $dean)->assertForbidden();
    }

    public function test_correction_can_delete_an_empty_trailing_week(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();
        $deleted = $weeks[3];

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks->take(3)->map(static fn ($week): array => [
                    'id' => $week->id,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])->all(),
                'delete_week_ids' => [$deleted->id],
            ])
            ->assertOk()
            ->assertJsonCount(3, 'data.weeks')
            ->assertJsonPath('data.ends_on', $weeks[2]->ends_on->toDateString());

        $this->assertDatabaseMissing('diary_weeks', ['id' => $deleted->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'week.deleted',
            'entity_type' => DiaryWeek::class,
            'entity_id' => $deleted->id,
        ]);

        $periodLog = AuditLog::query()
            ->where('action', 'diary.period_corrected')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame([$deleted->id], $periodLog->after['deleted_week_ids']);
    }

    public function test_correction_can_delete_a_filled_trailing_week(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();
        $deleted = $weeks[3];
        $path = "diaries/{$diary->id}/weeks/{$deleted->id}/report/report.pdf";
        Storage::disk('local')->put($path, 'report');

        $deleted->update([
            'status' => DiaryWeekStatus::Submitted->value,
            'report_path' => $path,
            'student_comment' => 'Ошибочная неделя',
        ]);
        $deleted->schoolConfirmations()->create([
            'user_id' => $this->external->id,
            'comment' => 'Подтверждено школой',
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks->take(3)->map(static fn ($week): array => [
                    'id' => $week->id,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])->all(),
                'delete_week_ids' => [$deleted->id],
            ])
            ->assertOk();

        $this->assertDatabaseMissing('diary_weeks', ['id' => $deleted->id]);
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseMissing('diary_week_school_confirmations', [
            'diary_week_id' => $deleted->id,
        ]);

        $log = AuditLog::query()
            ->where('action', 'week.deleted')
            ->where('entity_id', $deleted->id)
            ->firstOrFail();

        $this->assertSame('submitted', $log->before['status']);
        $this->assertSame($path, $log->before['report_path']);
        $this->assertSame('Ошибочная неделя', $log->before['student_comment']);
        $this->assertCount(1, $log->before['school_confirmations']);
    }

    public function test_rollback_keeps_the_deleted_week_and_its_report_file(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();
        $deleted = $weeks[3];
        $path = "diaries/{$diary->id}/weeks/{$deleted->id}/report/report.pdf";
        Storage::disk('local')->put($path, 'report');

        $deleted->update([
            'status' => DiaryWeekStatus::Submitted->value,
            'report_path' => $path,
        ]);

        AuditLog::creating(function (AuditLog $log): void {
            if ($log->action === 'diary.period_corrected') {
                throw new RuntimeException('audit failure');
            }
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($this->admin)
                ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                    'weeks' => $weeks->take(3)->map(static fn ($week): array => [
                        'id' => $week->id,
                        'starts_on' => $week->starts_on->toDateString(),
                        'ends_on' => $week->ends_on->toDateString(),
                    ])->all(),
                    'delete_week_ids' => [$deleted->id],
                ]);

            $this->fail('Ожидалось исключение при записи итогового аудита.');
        } catch (RuntimeException $exception) {
            $this->assertSame('audit failure', $exception->getMessage());
        }

        $this->assertDatabaseHas('diary_weeks', [
            'id' => $deleted->id,
            'report_path' => $path,
        ]);
        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'week.deleted',
            'entity_id' => $deleted->id,
        ]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'diary.period_corrected']);
    }

    public function test_added_week_after_a_friday_uses_the_next_full_monday_to_sunday(): void
    {
        $diary = $this->diaryFor('2026-01-05', '2026-01-09');
        $weeks = $diary->weeks()->orderBy('number')->get();
        $payload = $weeks->map(static fn ($week): array => [
            'id' => $week->id,
            'starts_on' => $week->starts_on->toDateString(),
            'ends_on' => $week->ends_on->toDateString(),
        ])->all();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $payload,
                'add_weeks' => [
                    ['starts_on' => '2026-01-12', 'ends_on' => '2026-01-18'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.ends_on', '2026-01-18');

        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 2,
            'starts_on' => '2026-01-12',
            'ends_on' => '2026-01-18',
        ]);

        $diary->refresh()->load('weeks');
        $payload = $diary->weeks->map(static fn ($week): array => [
            'id' => $week->id,
            'starts_on' => $week->starts_on->toDateString(),
            'ends_on' => $week->ends_on->toDateString(),
        ])->all();

        // Re-saving the table with the weekend gap and adding one more week.
        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $payload,
                'add_weeks' => [
                    ['starts_on' => '2026-01-19', 'ends_on' => '2026-01-25'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.ends_on', '2026-01-25');
    }

    public function test_added_week_must_be_exactly_seven_days(): void
    {
        $diary = $this->diaryFor('2026-01-05', '2026-01-09');
        $weeks = $diary->weeks()->orderBy('number')->get();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks->map(static fn ($week): array => [
                    'id' => $week->id,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])->all(),
                'add_weeks' => [
                    ['starts_on' => '2026-01-12', 'ends_on' => '2026-01-16'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('add_weeks');
    }

    public function test_correction_can_add_weeks_to_the_end(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();
        $weeks[0]->update(['status' => DiaryWeekStatus::Submitted->value]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks->map(static fn ($week): array => [
                    'id' => $week->id,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])->all(),
                'add_weeks' => [
                    ['starts_on' => '2026-02-02', 'ends_on' => '2026-02-08'],
                    ['starts_on' => '2026-02-09', 'ends_on' => '2026-02-15'],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(6, 'data.weeks')
            ->assertJsonPath('data.ends_on', '2026-02-15');

        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 5,
            'starts_on' => '2026-02-02',
            'ends_on' => '2026-02-08',
            'status' => DiaryWeekStatus::Draft->value,
        ]);
        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 6,
            'starts_on' => '2026-02-09',
            'ends_on' => '2026-02-15',
            'status' => DiaryWeekStatus::Draft->value,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.created']);

        $periodLog = AuditLog::query()
            ->where('action', 'diary.period_corrected')
            ->latest('id')
            ->firstOrFail();

        $this->assertCount(2, $periodLog->after['added_week_ids']);
    }

    public function test_correction_rejects_an_added_week_with_a_gap(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks->map(static fn ($week): array => [
                    'id' => $week->id,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])->all(),
                'add_weeks' => [
                    ['starts_on' => '2026-02-03', 'ends_on' => '2026-02-09'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('add_weeks');
    }

    public function test_correction_rejects_a_gap_between_added_weeks(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks->map(static fn ($week): array => [
                    'id' => $week->id,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])->all(),
                'add_weeks' => [
                    ['starts_on' => '2026-02-02', 'ends_on' => '2026-02-08'],
                    ['starts_on' => '2026-02-10', 'ends_on' => '2026-02-16'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('add_weeks');
    }

    public function test_correction_rejects_reversed_added_week_dates(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks->map(static fn ($week): array => [
                    'id' => $week->id,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])->all(),
                'add_weeks' => [
                    ['starts_on' => '2026-02-08', 'ends_on' => '2026-02-02'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('add_weeks.0.ends_on');
    }

    public function test_correction_can_delete_the_tail_and_add_new_weeks(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();
        $deleted = $weeks[3];

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks->take(3)->map(static fn ($week): array => [
                    'id' => $week->id,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])->all(),
                'delete_week_ids' => [$deleted->id],
                'add_weeks' => [
                    ['starts_on' => '2026-01-26', 'ends_on' => '2026-02-01'],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(4, 'data.weeks')
            ->assertJsonPath('data.ends_on', '2026-02-01');

        $this->assertDatabaseMissing('diary_weeks', ['id' => $deleted->id]);
        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 4,
            'starts_on' => '2026-01-26',
            'ends_on' => '2026-02-01',
            'status' => DiaryWeekStatus::Draft->value,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.deleted']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'week.created']);
    }

    public function test_correction_can_delete_a_filled_tail_and_add_a_week(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();
        $deleted = $weeks[3];
        $path = "diaries/{$diary->id}/weeks/{$deleted->id}/report/report.pdf";
        Storage::disk('local')->put($path, 'report');

        $deleted->update([
            'status' => DiaryWeekStatus::Submitted->value,
            'report_path' => $path,
            'student_comment' => 'Ошибочная неделя',
        ]);
        $deleted->schoolConfirmations()->create([
            'user_id' => $this->external->id,
            'comment' => 'Подтверждено школой',
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks->take(3)->map(static fn ($week): array => [
                    'id' => $week->id,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])->all(),
                'delete_week_ids' => [$deleted->id],
                'add_weeks' => [
                    ['starts_on' => '2026-01-26', 'ends_on' => '2026-02-01'],
                ],
            ])
            ->assertOk()
            ->assertJsonCount(4, 'data.weeks');

        $this->assertDatabaseMissing('diary_weeks', ['id' => $deleted->id]);
        $this->assertDatabaseMissing('diary_week_school_confirmations', [
            'diary_week_id' => $deleted->id,
        ]);
        Storage::disk('local')->assertMissing($path);

        $this->assertDatabaseHas('diary_weeks', [
            'diary_id' => $diary->id,
            'number' => 4,
            'starts_on' => '2026-01-26',
            'ends_on' => '2026-02-01',
            'status' => DiaryWeekStatus::Draft->value,
        ]);
    }

    public function test_scoped_staff_can_delete_a_trailing_week(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($faculty, $department, $group);
        $staff = $this->userWithRole('department_staff', ['department_id' => $department->id]);
        $diary = $this->diaryForStudent($student);
        $weeks = $diary->weeks()->orderBy('number')->get();
        $deleted = $weeks->last();

        $payload = $weeks->take(3)->map(static fn ($week): array => [
            'id' => $week->id,
            'starts_on' => $week->starts_on->toDateString(),
            'ends_on' => $week->ends_on->toDateString(),
        ])->all();

        $this->actingAs($staff)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $payload,
                'delete_week_ids' => [$deleted->id],
            ])
            ->assertOk()
            ->assertJsonCount(3, 'data.weeks');

        $this->assertDatabaseMissing('diary_weeks', ['id' => $deleted->id]);
    }

    public function test_staff_without_manage_past_cannot_delete_a_week(): void
    {
        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');
        $student = $this->reportStudent($faculty, $department, $group);
        $manager = $this->userWithPermissions(
            ['diaries.view', 'diaries.manage'],
            ['department_id' => $department->id],
        );
        $diary = $this->diaryForStudent($student);
        $weeks = $diary->weeks()->orderBy('number')->get();

        $this->actingAs($manager)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks->take(3)->map(static fn ($week): array => [
                    'id' => $week->id,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])->all(),
                'delete_week_ids' => [$weeks->last()->id],
            ])
            ->assertForbidden();
    }

    public function test_correction_rejects_deleting_a_non_trailing_week(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $weeks->except([1])->map(static fn ($week): array => [
                    'id' => $week->id,
                    'starts_on' => $week->starts_on->toDateString(),
                    'ends_on' => $week->ends_on->toDateString(),
                ])->values()->all(),
                'delete_week_ids' => [$weeks[1]->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('delete_week_ids')
            ->assertJsonPath(
                'errors.delete_week_ids.0',
                __('messages.diaries.only_trailing_weeks_deletable'),
            );
    }

    public function test_correction_rejects_deleting_all_weeks(): void
    {
        $diary = $this->diaryFor();
        $weeks = $diary->weeks()->orderBy('number')->get();

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => [[
                    'id' => $weeks[0]->id,
                    'starts_on' => $weeks[0]->starts_on->toDateString(),
                    'ends_on' => $weeks[0]->ends_on->toDateString(),
                ]],
                'delete_week_ids' => $weeks->pluck('id')->all(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('delete_week_ids')
            ->assertJsonPath(
                'errors.delete_week_ids.0',
                __('messages.diaries.last_week_required'),
            );
    }

    public function test_published_diary_period_is_locked(): void
    {
        $diary = $this->diaryFor();
        $diary->update(['final_grade' => 85]);

        $payload = $this->payload($diary, [
            ['starts_on' => '2026-01-06', 'ends_on' => '2026-01-12'],
            ['starts_on' => '2026-01-13', 'ends_on' => '2026-01-19'],
            ['starts_on' => '2026-01-20', 'ends_on' => '2026-01-26'],
            ['starts_on' => '2026-01-27', 'ends_on' => '2026-02-02'],
        ]);

        $this->correct($diary, $payload)
            ->assertStatus(422)
            ->assertJsonPath('code', 'published_period_locked');

        $this->assertSame('2026-01-05', $diary->fresh()->starts_on->toDateString());
    }

    public function test_all_weeks_must_be_present_and_belong_to_the_diary(): void
    {
        $diary = $this->diaryFor();
        $payload = $this->payload($diary, [
            ['starts_on' => '2026-01-06', 'ends_on' => '2026-01-12'],
            ['starts_on' => '2026-01-13', 'ends_on' => '2026-01-19'],
            ['starts_on' => '2026-01-20', 'ends_on' => '2026-01-26'],
            ['starts_on' => '2026-01-27', 'ends_on' => '2026-02-02'],
        ]);

        $this->correct($diary, array_slice($payload, 0, 3))
            ->assertStatus(422)
            ->assertJsonValidationErrors('weeks');

        $foreign = $this->diaryFor('2026-03-02', '2026-03-08');
        $extra = $this->payload($foreign, [['starts_on' => '2026-03-03', 'ends_on' => '2026-03-09']])[0];

        $this->correct($diary, [...$payload, $extra])
            ->assertStatus(422)
            ->assertJsonValidationErrors('weeks');
    }

    public function test_week_dates_must_be_contiguous_without_gaps_or_overlaps(): void
    {
        $diary = $this->diaryFor();

        $overlap = $this->payload($diary, [
            ['starts_on' => '2026-01-06', 'ends_on' => '2026-01-12'],
            ['starts_on' => '2026-01-12', 'ends_on' => '2026-01-18'],
            ['starts_on' => '2026-01-19', 'ends_on' => '2026-01-25'],
            ['starts_on' => '2026-01-26', 'ends_on' => '2026-02-01'],
        ]);

        $this->correct($diary, $overlap)
            ->assertStatus(422)
            ->assertJsonValidationErrors('weeks');

        $gap = $this->payload($diary, [
            ['starts_on' => '2026-01-06', 'ends_on' => '2026-01-12'],
            ['starts_on' => '2026-01-14', 'ends_on' => '2026-01-20'],
            ['starts_on' => '2026-01-21', 'ends_on' => '2026-01-27'],
            ['starts_on' => '2026-01-28', 'ends_on' => '2026-02-03'],
        ]);

        $this->correct($diary, $gap)
            ->assertStatus(422)
            ->assertJsonValidationErrors('weeks');
    }

    public function test_reversed_dates_are_validated(): void
    {
        $diary = $this->diaryFor();
        $payload = $this->payload($diary, [
            ['starts_on' => '2026-01-06', 'ends_on' => '2026-01-04'],
            ['starts_on' => '2026-01-13', 'ends_on' => '2026-01-19'],
            ['starts_on' => '2026-01-20', 'ends_on' => '2026-01-26'],
            ['starts_on' => '2026-01-27', 'ends_on' => '2026-02-02'],
        ]);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/diaries/{$diary->id}/period-correction", [
                'weeks' => $payload,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('weeks.0.ends_on');

        $this->assertSame('2026-01-05', $diary->fresh()->starts_on->toDateString());
    }
}
