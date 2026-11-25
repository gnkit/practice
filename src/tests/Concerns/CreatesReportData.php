<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Assignment;
use App\Models\Department;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\DiaryWeek;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\Program;
use App\Models\User;

trait CreatesReportData
{
    /**
     * @return array{0: Faculty, 1: Department, 2: Program, 3: Group}
     */
    protected function academicUnit(string $facultyName): array
    {
        $faculty = Faculty::factory()->create(['name_ru' => $facultyName]);
        $department = Department::factory()->create([
            'faculty_id' => $faculty->id,
            'name_ru' => 'Кафедра '.$facultyName,
        ]);
        $program = Program::factory()->create([
            'department_id' => $department->id,
            'name_ru' => 'Программа '.$facultyName,
        ]);
        $group = Group::factory()->create([
            'program_id' => $program->id,
            'name_ru' => 'Группа '.$facultyName,
            'code' => 'GR-'.$faculty->id,
        ]);

        return [$faculty, $department, $program, $group];
    }

    protected function reportStudent(
        Faculty $faculty,
        Department $department,
        Group $group,
        string $lastName = 'Студентов',
    ): User {
        $student = $this->userWithRole('student');
        $student->forceFill([
            'last_name' => $lastName,
            'first_name' => 'Иван',
            'faculty_id' => $faculty->id,
            'department_id' => $department->id,
            'group_id' => $group->id,
        ])->save();

        return $student;
    }

    protected function reportDiary(
        User $student,
        User $tutor,
        string $startsOn = '2026-01-05',
        string $endsOn = '2026-01-18',
        ?Order $order = null,
        ?Institution $institution = null,
    ): Diary {
        $order ??= Order::factory()->create();
        $institution ??= Institution::factory()->create();

        $assignment = Assignment::factory()->create([
            'order_id' => $order->id,
            'student_id' => $student->id,
            'institution_id' => $institution->id,
            'tutor_id' => $tutor->id,
        ]);

        return Diary::factory()->create([
            'assignment_id' => $assignment->id,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
        ]);
    }

    protected function reportWeek(
        Diary $diary,
        int $number,
        string $status = 'draft',
        bool $withReport = false,
        ?string $openUntil = null,
    ): DiaryWeek {
        return DiaryWeek::factory()->create([
            'diary_id' => $diary->id,
            'number' => $number,
            'status' => $status,
            'report_path' => $withReport ? 'diaries/'.$diary->id.'/report.pdf' : null,
            'submission_open_until' => $openUntil,
        ]);
    }

    protected function reportReviewer(Diary $diary, User $user, ?int $grade = null): DiaryReviewer
    {
        return DiaryReviewer::factory()->create([
            'diary_id' => $diary->id,
            'user_id' => $user->id,
            'grade' => $grade,
        ]);
    }
}
