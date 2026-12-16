<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Department;
use App\Models\Faculty;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Order;
use App\Models\Program;
use App\Models\User;
use App\Support\DataScope;
use App\Support\DiaryStatus;
use App\Support\UserPlacement;

/**
 * Filter options for the report screens. Reference endpoints require
 * reference.view, which CCiBP does not have, so reports expose their own
 * scoped option lists.
 */
final class ReportFilterService
{
    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function options(User $user): array
    {
        $scoped = ! $user->can('reports.view_all');
        $facultyScope = $scoped ? DataScope::facultyIds($user) : [];
        $departmentScope = $scoped ? DataScope::departmentIds($user) : [];

        if ($scoped && $facultyScope === [] && $departmentScope === []) {
            return [
                'faculties' => [],
                'departments' => [],
                'programs' => [],
                'groups' => [],
                'orders' => [],
                'institutions' => [],
                'tutors' => [],
                'statuses' => $this->statuses(),
            ];
        }

        $facultyIds = $facultyScope;
        $departmentIds = $departmentScope;

        if ($scoped) {
            if ($departmentScope !== []) {
                $facultyIds = array_merge(
                    $facultyIds,
                    Department::query()
                        ->whereIn('id', $departmentScope)
                        ->pluck('faculty_id')
                        ->map(static fn (mixed $id): int => (int) $id)
                        ->all(),
                );
            }

            if ($facultyScope !== []) {
                $departmentIds = array_merge(
                    $departmentIds,
                    Department::query()
                        ->whereIn('faculty_id', $facultyScope)
                        ->pluck('id')
                        ->map(static fn (mixed $id): int => (int) $id)
                        ->all(),
                );
            }

            $facultyIds = array_values(array_unique($facultyIds));
            $departmentIds = array_values(array_unique($departmentIds));
        }

        $programIds = $scoped
            ? Program::query()
                ->whereIn('department_id', $departmentIds)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all()
            : [];

        $faculties = Faculty::query()
            ->when($scoped, fn ($query) => $query->whereIn('id', $facultyIds))
            ->orderBy('name_ru')
            ->get(['id', 'name_ru'])
            ->map(static fn (Faculty $faculty): array => [
                'id' => $faculty->id,
                'name' => $faculty->name_ru,
            ])
            ->all();

        $departments = Department::query()
            ->when($scoped, fn ($query) => $query->whereIn('id', $departmentIds))
            ->orderBy('name_ru')
            ->get(['id', 'faculty_id', 'name_ru'])
            ->map(static fn (Department $department): array => [
                'id' => $department->id,
                'faculty_id' => $department->faculty_id,
                'name' => $department->name_ru,
            ])
            ->all();

        $programs = Program::query()
            ->when($scoped, fn ($query) => $query->whereIn('id', $programIds))
            ->orderBy('name_ru')
            ->get(['id', 'department_id', 'code', 'name_ru'])
            ->map(static fn (Program $program): array => [
                'id' => $program->id,
                'department_id' => $program->department_id,
                'code' => $program->code,
                'name' => $program->name_ru,
            ])
            ->all();

        $groups = Group::query()
            ->when($scoped, fn ($query) => $query->whereIn('program_id', $programIds))
            ->orderBy('name_ru')
            ->get(['id', 'program_id', 'code', 'name_ru', 'course'])
            ->map(static fn (Group $group): array => [
                'id' => $group->id,
                'program_id' => $group->program_id,
                'code' => $group->code,
                'name' => $group->name_ru,
                'course' => $group->course,
            ])
            ->all();

        $tutors = User::query()->role('teacher');

        if ($scoped) {
            UserPlacement::applyScope($tutors, $facultyIds, $departmentIds);
        }

        $tutors = $tutors
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get()
            ->map(static fn (User $tutor): array => [
                'id' => $tutor->id,
                'full_name' => $tutor->full_name,
            ])
            ->all();

        $ordersQuery = Order::query();
        DataScope::applyToOrders($ordersQuery, $user);

        $visibleInstitutionIds = ReportQuery::base($user, [])
            ->join('assignments', 'assignments.id', '=', 'diaries.assignment_id')
            ->distinct()
            ->pluck('assignments.institution_id')
            ->filter()
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        return [
            'faculties' => $faculties,
            'departments' => $departments,
            'programs' => $programs,
            'groups' => $groups,
            'orders' => $ordersQuery
                ->orderByDesc('id')
                ->get(['id', 'number'])
                ->map(static fn (Order $order): array => [
                    'id' => $order->id,
                    'number' => $order->number,
                ])
                ->all(),
            'institutions' => Institution::query()
                ->whereIn('id', $visibleInstitutionIds)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(static fn (Institution $institution): array => [
                    'id' => $institution->id,
                    'name' => $institution->name,
                ])
                ->all(),
            'tutors' => $tutors,
            'statuses' => $this->statuses(),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function statuses(): array
    {
        $statuses = [
            DiaryStatus::DRAFT,
            DiaryStatus::IN_PROGRESS,
            DiaryStatus::SUBMITTED,
            DiaryStatus::CHECKED,
            DiaryStatus::GRADED,
        ];

        return array_map(
            static fn (string $status): array => [
                'value' => $status,
                'label' => DiaryStatus::label($status),
            ],
            $statuses,
        );
    }
}
