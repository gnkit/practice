<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\DiaryWeek;
use App\Services\Diaries\SubmissionWindow;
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
        $week = $this->route('week');
        $limit = $week instanceof DiaryWeek
            ? SubmissionWindow::returnMax($week)->toDateString()
            : CarbonImmutable::today()->addDays(SubmissionWindow::MAX_EXTENSION_DAYS)->toDateString();

        return [
            'reviewer_comment' => ['required', 'string', 'min:5', 'max:500'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.$limit],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reviewer_comment.required' => __('messages.validation.return.comment_required'),
            'reviewer_comment.min' => __('messages.validation.return.comment_min'),
            'reviewer_comment.max' => __('messages.validation.comment.max'),
            'until.required' => __('messages.validation.return.until_required'),
            'until.after_or_equal' => __('messages.validation.return.until_past'),
            'until.before_or_equal' => __('messages.validation.return.too_long'),
        ];
    }
}
