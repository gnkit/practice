<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\DiaryReviewerKind;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Support\DataScope;
use App\Support\UserPlacement;
use Illuminate\Database\Eloquent\Builder;

/**
 * Shared query setup and row formatting for all report services.
 */
final class ReportQuery
{
    /** @var list<string> */
    public const RELATIONS = [
        'assignment.order',
        'assignment.institution',
        'assignment.student.faculty',
        'assignment.student.department',
        'assignment.student.group.program.department.faculty',
        'assignment.student.program.department.faculty',
        'weeks',
        'reviewers.user.roles',
    ];

    /**
     * Faculty progress only needs the final grade, so reviewers are not loaded.
     *
     * @var list<string>
     */
    public const FACULTY_RELATIONS = [
        'assignment.order',
        'assignment.institution',
        'assignment.student.faculty',
        'assignment.student.department',
        'assignment.student.group.program.department.faculty',
        'assignment.student.program.department.faculty',
        'weeks',
    ];

    /**
     * @param  list<string>|null  $relations
     * @return Builder<Diary>
     */
    public static function base(User $viewer, ?array $relations = null): Builder
    {
        $query = Diary::query()->with($relations ?? self::RELATIONS);

        DataScope::applyToReports($query, $viewer);

        return $query;
    }

    /**
     * Draft weeks whose effective deadline is before the given date.
     * Bindings: one date (today).
     *
     * @return literal-string
     */
    public static function overdueWeeksSql(): string
    {
        return '(select count(*) from diary_weeks'
            .' where diary_weeks.diary_id = diaries.id'
            ." and diary_weeks.status = 'draft'"
            .' and greatest('
            .'date_add(diary_weeks.ends_on, interval 1 day),'
            .'coalesce(diary_weeks.submission_open_until, diary_weeks.ends_on)'
            .') < ?)';
    }

    /**
     * @param  Builder<Diary>  $query
     * @param  array<string, mixed>  $filters
     */
    public static function applyFilters(Builder $query, array $filters): void
    {
        $orderId = (int) ($filters['order_id'] ?? 0);
        if ($orderId > 0) {
            $query->whereHas('assignment', fn (Builder $assignment) => $assignment->where('order_id', $orderId));
        }

        $institutionId = (int) ($filters['institution_id'] ?? 0);
        if ($institutionId > 0) {
            $query->whereHas(
                'assignment',
                fn (Builder $assignment) => $assignment->where('institution_id', $institutionId),
            );
        }

        $tutorId = (int) ($filters['tutor_id'] ?? 0);
        if ($tutorId > 0) {
            $query->whereHas('assignment', fn (Builder $assignment) => $assignment->where('tutor_id', $tutorId));
        }

        $groupId = (int) ($filters['group_id'] ?? 0);
        if ($groupId > 0) {
            $query->whereHas(
                'assignment.student',
                fn (Builder $student) => $student->where('group_id', $groupId),
            );
        }

        $programId = (int) ($filters['program_id'] ?? 0);
        if ($programId > 0) {
            $query->whereHas('assignment.student', function (Builder $student) use ($programId): void {
                $student->where(function (Builder $inner) use ($programId): void {
                    // The group chain wins when it has a programme; a
                    // group-less student falls back to users.program_id.
                    $inner->whereHas(
                        'group',
                        fn (Builder $group) => $group
                            ->where('program_id', $programId)
                            ->whereHas('program.department'),
                    )->orWhere(function (Builder $fallback) use ($programId): void {
                        $fallback->whereDoesntHave('group.program.department')
                            ->where('program_id', $programId);
                    });
                });
            });
        }

        $facultyId = (int) ($filters['faculty_id'] ?? 0);
        if ($facultyId > 0) {
            $query->whereHas(
                'assignment.student',
                fn (Builder $student) => UserPlacement::whereFaculty($student, [$facultyId]),
            );
        }

        $departmentId = (int) ($filters['department_id'] ?? 0);
        if ($departmentId > 0) {
            $query->whereHas(
                'assignment.student',
                fn (Builder $student) => UserPlacement::whereDepartment($student, [$departmentId]),
            );
        }
    }

    /**
     * @return array{
     *     student: array{id: int, full_name: string, iin: string|null},
     *     group: array{id: int, code: string, name: string, course: int}|null,
     *     program: array{id: int, code: string, name: string}|null,
     *     department: array{id: int, name: string}|null,
     *     faculty: array{id: int, name: string}|null,
     *     course: int|null,
     *     order: array{id: int, number: string},
     *     institution: array{id: int, name: string},
     *     period: array{starts_on: string, ends_on: string}
     * }
     */
    public static function context(Diary $diary): array
    {
        $student = $diary->assignment->student;
        $placement = UserPlacement::context($student);
        $group = $placement['group'];
        $program = $placement['program'];
        $department = $placement['department'];
        $faculty = $placement['faculty'];

        return [
            'student' => [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'iin' => $student->iin,
            ],
            'group' => $group === null ? null : [
                'id' => $group->id,
                'code' => $group->code,
                'name' => $group->name_ru,
                'course' => $group->course,
            ],
            'program' => $program === null ? null : [
                'id' => $program->id,
                'code' => $program->code,
                'name' => $program->name_ru,
            ],
            'department' => $department === null ? null : [
                'id' => $department->id,
                'name' => $department->name_ru,
            ],
            'faculty' => $faculty === null ? null : [
                'id' => $faculty->id,
                'name' => $faculty->name_ru,
            ],
            'course' => $group?->course,
            'order' => [
                'id' => $diary->assignment->order->id,
                'number' => $diary->assignment->order->number,
            ],
            'institution' => [
                'id' => $diary->assignment->institution->id,
                'name' => $diary->assignment->institution->name,
            ],
            'period' => [
                'starts_on' => $diary->starts_on->toDateString(),
                'ends_on' => $diary->ends_on->toDateString(),
            ],
        ];
    }

    /**
     * @return list<array{
     *     id: int,
     *     user_id: int,
     *     full_name: string,
     *     role: string,
     *     role_label: string,
     *     grade: int|null
     * }>
     */
    public static function reviewers(Diary $diary): array
    {
        $diary->loadMissing('reviewers.user.roles');

        /** @var list<array{id: int, user_id: int, full_name: string, role: string, role_label: string, grade: int|null}> $reviewers */
        $reviewers = $diary->reviewers
            ->map(function (DiaryReviewer $reviewer) use ($diary): array {
                $kind = DiaryReviewerKind::for($reviewer, $diary);

                return [
                    'id' => $reviewer->id,
                    'user_id' => $reviewer->user_id,
                    'full_name' => $reviewer->user->full_name,
                    'role' => $kind->value,
                    'role_label' => $kind->label(),
                    'grade' => $reviewer->grade,
                ];
            })
            ->values()
            ->all();

        return $reviewers;
    }

    /**
     * @param  list<array{grade: int|null}>  $reviewers
     */
    public static function average(array $reviewers): ?float
    {
        if ($reviewers === []) {
            return null;
        }

        foreach ($reviewers as $reviewer) {
            if ($reviewer['grade'] === null) {
                return null;
            }
        }

        return round(array_sum(array_column($reviewers, 'grade')) / count($reviewers), 2);
    }
}
