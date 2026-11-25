<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

class PerformanceReportRequest extends ReportRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            ...$this->commonRules(),
            'min_overdue' => ['nullable', 'integer', 'min:0', 'max:100'],
        ];
    }
}
