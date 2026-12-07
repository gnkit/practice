<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Models\Institution;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesReportData;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ReviewerOptionsTest extends TestCase
{
    use CreatesReportData;
    use CreatesUsers;
    use RefreshDatabase;

    private User $head;

    private User $student;

    private User $tutor;

    private User $external;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        [$faculty, $department, , $group] = $this->academicUnit('Факультет А');

        $this->head = $this->userWithRole('department_head', [
            'department_id' => $department->id,
        ]);
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->reportStudent($faculty, $department, $group);
        $this->external = $this->userWithRole('external_reviewer', [
            'last_name' => 'Внешний',
            'first_name' => 'Безкафедры',
            'iin' => '990101300188',
        ]);
    }

    public function test_unplaced_external_is_visible_only_through_the_diary_scoped_options(): void
    {
        $diary = $this->reportDiary(
            $this->student,
            $this->tutor,
            institution: Institution::factory()->create(),
        );
        $diary->reviewers()->create(['user_id' => $this->tutor->id]);

        $users = $this->actingAs($this->head)
            ->getJson('/api/v1/users?filter[role]=external_reviewer')
            ->assertOk()
            ->json('data');

        $this->assertNotContains($this->external->id, array_column($users, 'id'));

        $this->actingAs($this->head)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-options")
            ->assertOk()
            ->assertJsonFragment([
                'id' => $this->external->id,
                'full_name' => 'Внешний Безкафедры',
                'iin' => '990101300188',
            ]);
    }

    public function test_options_search_by_name_and_iin_and_exclude_existing_reviewers(): void
    {
        $diary = $this->reportDiary(
            $this->student,
            $this->tutor,
            institution: Institution::factory()->create(),
        );
        $diary->reviewers()->create(['user_id' => $this->tutor->id]);
        $already = $this->userWithRole('external_reviewer', [
            'last_name' => 'Уже',
            'first_name' => 'Добавлен',
            'iin' => '990101300189',
        ]);
        $diary->reviewers()->create(['user_id' => $already->id]);

        $byName = $this->actingAs($this->head)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-options?q=Безкафедры")
            ->assertOk()
            ->json('data');

        $this->assertSame([$this->external->id], array_column($byName, 'id'));

        $byIin = $this->actingAs($this->head)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-options?q=990101300188")
            ->assertOk()
            ->json('data');

        $this->assertSame([$this->external->id], array_column($byIin, 'id'));

        $all = $this->actingAs($this->head)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-options")
            ->assertOk()
            ->json('data');

        $this->assertNotContains($already->id, array_column($all, 'id'));
        $this->assertNotContains($this->tutor->id, array_column($all, 'id'));
    }

    public function test_options_exclude_blocked_external_reviewers(): void
    {
        $diary = $this->reportDiary(
            $this->student,
            $this->tutor,
            institution: Institution::factory()->create(),
        );
        $diary->reviewers()->create(['user_id' => $this->tutor->id]);

        $this->external->forceFill(['status' => 'blocked'])->save();

        $data = $this->actingAs($this->head)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-options?q=Безкафедры")
            ->assertOk()
            ->json('data');

        $this->assertSame([], $data);
    }

    public function test_options_are_limited_to_twenty(): void
    {
        $diary = $this->reportDiary(
            $this->student,
            $this->tutor,
            institution: Institution::factory()->create(),
        );
        $diary->reviewers()->create(['user_id' => $this->tutor->id]);

        for ($index = 0; $index < 25; $index++) {
            $this->userWithRole('external_reviewer', [
                'last_name' => 'Оценивающий',
                'first_name' => 'Номер',
                'iin' => '9901013002'.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
            ]);
        }

        $data = $this->actingAs($this->head)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-options")
            ->assertOk()
            ->json('data');

        $this->assertCount(20, $data);
    }

    public function test_foreign_diary_is_forbidden_and_guest_is_unauthenticated(): void
    {
        [$facultyB, $departmentB, , $groupB] = $this->academicUnit('Факультет Б');
        $foreignStudent = $this->reportStudent($facultyB, $departmentB, $groupB, 'Чужой');
        $foreignDiary = $this->reportDiary($foreignStudent, $this->tutor);

        $this->getJson("/api/v1/diaries/{$foreignDiary->id}/reviewer-options")
            ->assertUnauthorized();

        $this->actingAs($this->head)
            ->getJson("/api/v1/diaries/{$foreignDiary->id}/reviewer-options")
            ->assertForbidden();
    }

    public function test_published_diary_requires_regrade_for_options(): void
    {
        $diary = $this->reportDiary(
            $this->student,
            $this->tutor,
            institution: Institution::factory()->create(),
        );
        $diary->reviewers()->create(['user_id' => $this->tutor->id]);
        $diary->update(['final_grade' => 85]);

        $this->actingAs($this->head)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-options")
            ->assertOk();

        $this->revokeRolePermission($this->head, 'diaries.regrade');

        $this->actingAs($this->head)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-options")
            ->assertForbidden();
    }
}
