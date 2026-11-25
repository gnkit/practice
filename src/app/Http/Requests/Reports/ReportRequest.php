<?php

declare(strict_types=1);

namespace App\Http\Requests\Reports;

use App\Support\DiaryStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class ReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function commonRules(): array
    {
        return [
            'order_id' => ['nullable', 'integer', 'min:1', Rule::exists('orders', 'id')->whereNull('deleted_at')],
            'institution_id' => ['nullable', 'integer', 'min:1', Rule::exists('institutions', 'id')->whereNull('deleted_at')],
            'tutor_id' => ['nullable', 'integer', 'min:1', 'exists:users,id'],
            'faculty_id' => ['nullable', 'integer', 'min:1', Rule::exists('faculties', 'id')->whereNull('deleted_at')],
            'department_id' => ['nullable', 'integer', 'min:1', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'program_id' => ['nullable', 'integer', 'min:1', Rule::exists('programs', 'id')->whereNull('deleted_at')],
            'group_id' => ['nullable', 'integer', 'min:1', Rule::exists('groups', 'id')->whereNull('deleted_at')],
            'status' => ['nullable', 'string', Rule::in([
                DiaryStatus::DRAFT,
                DiaryStatus::IN_PROGRESS,
                DiaryStatus::SUBMITTED,
                DiaryStatus::CHECKED,
                DiaryStatus::GRADED,
            ])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        /** @var array<string, mixed> $filters */
        $filters = $this->validated();

        return $filters;
    }
}
