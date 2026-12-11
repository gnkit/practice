<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Models\Faculty;
use App\Models\User;
use App\Support\LocalizedName;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Faculty progress aggregates diaries by the student's faculty. It is grouped
 * by faculty (not by group) to keep the legacy report shape.
 */
final class FacultyProgressService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function build(
        User $viewer,
        array $filters,
        ?int $page = null,
        ?int $perPage = null,
    ): array {
        $today = CarbonImmutable::today()->toDateString();
        $deadline = 'greatest('
            .'date_add(dw.ends_on, interval 1 day),'
            .'coalesce(dw.submission_open_until, dw.ends_on)'
            .') < ?';

        $query = ReportQuery::base($viewer, []);
        ReportQuery::applyFilters($query, $filters);

        $query
            ->join('assignments as fa', 'fa.id', '=', 'diaries.assignment_id')
            ->join('users as fu', 'fu.id', '=', 'fa.student_id')
            ->leftJoin('groups as fg', 'fg.id', '=', 'fu.group_id')
            ->leftJoin('programs as fgp', 'fgp.id', '=', 'fg.program_id')
            ->leftJoin('departments as fgd', 'fgd.id', '=', 'fgp.department_id')
            ->leftJoin('faculties as fgf', 'fgf.id', '=', 'fgd.faculty_id')
            ->leftJoin('programs as fup', function (JoinClause $join): void {
                $join->on('fup.id', '=', 'fu.program_id')
                    ->whereNull('fgd.id');
            })
            ->leftJoin('departments as fud', function (JoinClause $join): void {
                $join->on('fud.id', '=', 'fup.department_id')
                    ->whereNull('fgd.id');
            })
            ->leftJoin('faculties as fuff', function (JoinClause $join): void {
                $join->on('fuff.id', '=', 'fud.faculty_id')
                    ->whereNull('fgd.id');
            })
            ->leftJoin('departments as fud2', function (JoinClause $join): void {
                $join->on('fud2.id', '=', 'fu.department_id')
                    ->whereNull('fgd.id')
                    ->whereNull('fup.id');
            })
            ->leftJoin('faculties as fudf', function (JoinClause $join): void {
                $join->on('fudf.id', '=', 'fud2.faculty_id')
                    ->whereNull('fgd.id')
                    ->whereNull('fup.id');
            })
            ->leftJoin('faculties as fdf', function (JoinClause $join): void {
                $join->on('fdf.id', '=', 'fu.faculty_id')
                    ->whereNull('fgd.id')
                    ->whereNull('fup.id')
                    ->whereNull('fud2.id');
            });

        $query
            ->selectRaw('diaries.id as diary_id')
            ->selectRaw('fa.student_id as student_id')
            ->selectRaw('diaries.final_grade as final_grade')
            ->selectRaw('coalesce(fgf.id, fuff.id, fudf.id, fdf.id, 0) as faculty_id')
            ->selectRaw("coalesce(fgf.name_ru, fuff.name_ru, fudf.name_ru, fdf.name_ru, '') as faculty_name")
            ->selectRaw('(select count(*) from diary_weeks dw where dw.diary_id = diaries.id) as weeks')
            ->selectRaw("(select count(*) from diary_weeks dw where dw.diary_id = diaries.id and {$deadline}) as past_weeks", [$today])
            ->selectRaw("(select count(*) from diary_weeks dw where dw.diary_id = diaries.id and dw.status = 'submitted') as submitted", [])
            ->selectRaw("(select count(*) from diary_weeks dw where dw.diary_id = diaries.id and dw.status = 'checked') as checked", [])
            ->selectRaw("(select count(*) from diary_weeks dw where dw.diary_id = diaries.id and dw.status = 'draft' and {$deadline}) as overdue", [$today])
            ->selectRaw("(select count(*) from diary_weeks dw where dw.diary_id = diaries.id and dw.status = 'draft' and dw.report_path is null and {$deadline}) as without_report", [$today]);

        $aggregates = DB::query()
            ->fromSub($query, 'd');

        $total = (int) (clone $aggregates)
            ->distinct()
            ->count('d.faculty_id');

        $rowsQuery = $aggregates
            ->selectRaw('d.faculty_id')
            ->selectRaw('max(d.faculty_name) as faculty_name')
            ->selectRaw('count(distinct d.student_id) as students')
            ->selectRaw('count(distinct d.diary_id) as diaries')
            ->selectRaw('sum(d.weeks) as weeks')
            ->selectRaw('sum(d.past_weeks) as past_weeks')
            ->selectRaw('sum(d.submitted) as submitted')
            ->selectRaw('sum(d.checked) as checked')
            ->selectRaw('sum(d.overdue) as overdue')
            ->selectRaw('sum(d.without_report) as without_report')
            ->selectRaw('sum(case when d.final_grade is not null then 1 else 0 end) as published')
            ->selectRaw('sum(case when d.final_grade > 70 then 1 else 0 end) as success')
            ->selectRaw('avg(case when d.final_grade is not null then d.final_grade end) as average')
            ->groupBy('d.faculty_id')
            ->orderBy('faculty_name');

        if ($perPage !== null && $perPage > 0) {
            $rowsQuery->forPage(max(1, $page ?? 1), $perPage);
        }

        $aggregates = $rowsQuery->get();

        $rows = [];

        foreach ($aggregates as $row) {
            $facultyId = (int) $row->faculty_id;
            $weeks = (int) $row->weeks;
            $done = (int) $row->submitted + (int) $row->checked;

            $rows[] = [
                'faculty' => $facultyId === 0 ? null : [
                    'id' => $facultyId,
                    'name' => (string) $row->faculty_name,
                ],
                'students' => (int) $row->students,
                'diaries' => (int) $row->diaries,
                'weeks' => $weeks,
                'past_weeks' => (int) $row->past_weeks,
                'submitted' => (int) $row->submitted,
                'checked' => (int) $row->checked,
                'overdue' => (int) $row->overdue,
                'without_report' => (int) $row->without_report,
                'progress' => $weeks > 0 ? round($done / $weeks * 100, 1) : 0.0,
                'published' => (int) $row->published,
                'average' => $row->average === null ? null : round((float) $row->average, 2),
                'success' => (int) $row->success,
            ];
        }

        $facultyIds = array_values(array_filter(array_map(
            static fn (array $row): ?int => $row['faculty']['id'] ?? null,
            $rows,
        )));

        /** @var array<int, string> $localizedNames */
        $localizedNames = Faculty::query()
            ->whereIn('id', $facultyIds)
            ->get()
            ->mapWithKeys(static fn (Faculty $faculty): array => [
                (int) $faculty->id => LocalizedName::resolve(
                    $faculty->name_ru,
                    $faculty->name_kk,
                    $faculty->name_en,
                ),
            ])
            ->all();

        foreach ($rows as &$row) {
            if ($row['faculty'] === null) {
                continue;
            }

            $row['faculty']['name'] = $localizedNames[(int) $row['faculty']['id']]
                ?? $row['faculty']['name'];
        }
        unset($row);

        return [
            'rows' => $rows,
            'total' => $total,
        ];
    }
}
