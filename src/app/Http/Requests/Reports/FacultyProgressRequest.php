<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

class FacultyProgressRequest extends ReportRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = $this->commonRules();
        unset($rules['status']);

        return $rules;
    }
}
