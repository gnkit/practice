<?php

declare(strict_types=1);

namespace App\Exports\Reports;

use App\Exports\Concerns\SanitizesFormulaCells;
use Illuminate\Support\Enumerable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class FacultyProgressExport implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithTitle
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
            $row['faculty']['name'] ?? __('reports.unknown_faculty'),
            $row['students'],
            $row['diaries'],
            $row['weeks'],
            $row['past_weeks'],
            $row['submitted'],
            $row['checked'],
            $row['overdue'],
            $row['without_report'],
            $row['progress'],
            $row['published'],
            $row['average'],
            $row['success'],
        ]);
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            __('reports.headings.faculty'),
            __('reports.headings.students'),
            __('reports.headings.diaries'),
            __('reports.headings.weeks'),
            __('reports.headings.past_weeks'),
            __('reports.headings.submitted'),
            __('reports.headings.checked'),
            __('reports.headings.overdue'),
            __('reports.headings.without_report'),
            __('reports.headings.progress'),
            __('reports.headings.published_finals'),
            __('reports.headings.average_final'),
            __('reports.headings.success'),
        ];
    }

    public function title(): string
    {
        return __('reports.titles.faculty_progress');
    }
}
