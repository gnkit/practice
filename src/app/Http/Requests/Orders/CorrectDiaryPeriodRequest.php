<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Diary;
use Illuminate\Foundation\Http\FormRequest;

class CorrectDiaryPeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        $diary = $this->route('diary');

        return $diary instanceof Diary
            && $this->user() !== null
            && $this->user()->can('correctPeriod', $diary);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'weeks' => ['required', 'array', 'min:1'],
            'weeks.*.id' => ['required', 'integer', 'distinct'],
            'weeks.*.starts_on' => ['required', 'date_format:Y-m-d'],
            'weeks.*.ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:weeks.*.starts_on'],
            'delete_week_ids' => ['sometimes', 'array', 'max:100'],
            'delete_week_ids.*' => ['integer', 'distinct'],
            'add_weeks' => ['sometimes', 'array', 'max:52'],
            'add_weeks.*.starts_on' => ['required', 'date_format:Y-m-d'],
            'add_weeks.*.ends_on' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:add_weeks.*.starts_on',
            ],
        ];
    }
}
