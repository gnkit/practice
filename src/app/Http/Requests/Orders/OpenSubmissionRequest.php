<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\DiaryWeek;
use App\Services\Diaries\SubmissionWindow;
use Illuminate\Foundation\Http\FormRequest;

class OpenSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $week = $this->route('week');

        return $week instanceof DiaryWeek
            && $this->user() !== null
            && $this->user()->can('openSubmission', $week);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $limit = SubmissionWindow::maxOpenUntil()->toDateString();

        return [
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.$limit],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'until.required' => __('messages.validation.submission.until_required'),
            'until.after_or_equal' => __('messages.validation.submission.until_past'),
            'until.before_or_equal' => __('messages.validation.submission.too_long'),
            'reason.required' => __('messages.validation.submission.reason_required'),
            'reason.min' => __('messages.validation.submission.reason_min'),
            'reason.max' => __('messages.validation.submission.reason_max'),
        ];
    }
}
