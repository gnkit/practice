<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

class GradeSheetRequest extends ReportRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->commonRules();
    }
}
