<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\DiaryWeek;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDiaryWeekRequest extends FormRequest
{
    public function authorize(): bool
    {
        $week = $this->route('week');

        return $week instanceof DiaryWeek
            && $this->user() !== null
            && $this->user()->can('update', $week);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_comment' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'student_comment.max' => __('messages.validation.comment.max'),
        ];
    }
}
