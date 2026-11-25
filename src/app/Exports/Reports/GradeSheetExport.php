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

class GradeSheetExport implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithTitle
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
            $row['faculty']['name'] ?? null,
            $row['order']['number'],
            $row['institution']['name'],
            $row['period']['starts_on'].' — '.$row['period']['ends_on'],
            PerformanceReportExport::reviewers($row['reviewers']),
            $row['average'],
            $row['final_grade'],
            DiaryStatus::label($row['status']),
            $row['published'] ? 'Да' : 'Нет',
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
            'Факультет',
            'Приказ',
            'Организация',
            'Период',
            'Оценивающие',
            'Средний балл',
            'Итог',
            'Статус',
            'Опубликован',
        ];
    }

    public function title(): string
    {
        return 'Ведомость';
    }
}
