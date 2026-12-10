<?php

declare(strict_types=1);

namespace App\Exports\Reports;

use App\Exports\Concerns\SanitizesFormulaCells;
use App\Support\DiaryStatus;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class PerformanceReportExport implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithTitle
{
    use SanitizesFormulaCells;

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(private readonly array $rows) {}

    /**
     * @return Enumerable<int, mixed>
     */
    public function collection(): Enumerable
    {
        return collect($this->rows)->map(fn (array $row): array => [
            $row['student']['full_name'],
            $row['student']['iin'],
            $row['group']['name'] ?? null,
            $row['course'],
            $row['faculty']['name'] ?? null,
            $row['department']['name'] ?? null,
            $row['program']['name'] ?? null,
            $row['order']['number'],
            $row['institution']['name'],
            $row['period']['starts_on'].' — '.$row['period']['ends_on'],
            $row['total_weeks'],
            $row['past_weeks'],
            $row['overdue_weeks'],
            $row['without_report'],
            self::reviewers($row['reviewers']),
            $row['average'],
            $row['final_grade'],
            DiaryStatus::label($row['status']),
        ]);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            __('reports.headings.student'),
            __('reports.headings.iin'),
            __('reports.headings.group'),
            __('reports.headings.course'),
            __('reports.headings.faculty'),
            __('reports.headings.department'),
            __('reports.headings.program'),
            __('reports.headings.order'),
            __('reports.headings.institution'),
            __('reports.headings.period'),
            __('reports.headings.total_weeks'),
            __('reports.headings.past_weeks'),
            __('reports.headings.overdue'),
            __('reports.headings.without_report'),
            __('reports.headings.reviewers'),
            __('reports.headings.average'),
            __('reports.headings.final_grade'),
            __('reports.headings.status'),
        ];
    }

    public function title(): string
    {
        return __('reports.titles.performance');
    }

    /**
     * @param  list<array{full_name: string, role_label: string, grade: int|null}>  $reviewers
     */
    public static function reviewers(array $reviewers): string
    {
        $parts = array_map(
            static fn (array $reviewer): string => $reviewer['full_name']
                .' ('.$reviewer['role_label'].')'
                .($reviewer['grade'] === null ? '' : ' — '.$reviewer['grade']),
            $reviewers,
        );

        return implode('; ', $parts);
    }
}
