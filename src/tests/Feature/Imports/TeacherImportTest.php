<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use App\Models\Department;
use App\Models\Faculty;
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

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('local');

        $faculty = Faculty::factory()->create(['name_ru' => 'Факультет ИТ']);
        $this->department = Department::factory()->create([
            'faculty_id' => $faculty->id,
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
        $this->assertSame('Доцент', $teacher->position);
        $this->assertSame('к.т.н.', $teacher->academic_degree);
        $this->assertSame('pending', $teacher->status);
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
}
