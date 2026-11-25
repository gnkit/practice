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
            'Студент',
            'ИИН',
            'Группа',
            'Курс',
            'Факультет',
            'Кафедра',
            'Программа',
            'Приказ',
            'Организация',
            'Период',
            'Всего недель',
            'Прошло недель',
            'Просрочено',
            'Без отчёта',
            'Оценивающие',
            'Средний балл',
            'Итог',
            'Статус',
        ];
    }

    public function title(): string
    {
        return 'Успеваемость';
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
