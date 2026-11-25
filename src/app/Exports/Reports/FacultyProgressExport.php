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
            $row['faculty']['name'] ?? 'Не указан',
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
            'Факультет',
            'Студентов',
            'Дневников',
            'Всего недель',
            'Прошло недель',
            'Сдано',
            'Проверено',
            'Просрочено',
            'Без отчёта',
            'Прогресс, %',
            'Опубликовано итогов',
            'Средний итог',
            'Успешно опубликованных (> 70)',
        ];
    }

    public function title(): string
    {
        return 'Прогресс по факультетам';
    }
}
