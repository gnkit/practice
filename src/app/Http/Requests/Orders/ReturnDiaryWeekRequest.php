<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\DiaryWeek;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class ReturnDiaryWeekRequest extends FormRequest
{
    public function authorize(): bool
    {
        $week = $this->route('week');

        return $week instanceof DiaryWeek
            && $this->user() !== null
            && $this->user()->can('returnWeek', $week);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $limit = CarbonImmutable::today()->addDays(30)->toDateString();

        return [
            'reviewer_comment' => ['required', 'string', 'min:5', 'max:2000'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.$limit],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reviewer_comment.required' => 'Опишите, что нужно исправить.',
            'reviewer_comment.min' => 'Комментарий: минимум 5 символов.',
            'until.required' => 'Укажите дедлайн возврата.',
            'until.after_or_equal' => 'Дедлайн не может быть в прошлом.',
            'until.before_or_equal' => 'Дедлайн — не больше 30 дней.',
        ];
    }
}
