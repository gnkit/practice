<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\User;
use App\Services\Diaries\SubmissionWindow;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Group submission-window extension (093): every selected diary gets the
 * same deadline and reason. Scope is all-or-nothing and is verified per row
 * in DiaryWeekService before anything is written.
 */
class BulkOpenSubmissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        // The tutor branch of the single endpoint is deliberately not used
        // here: ППС extends individually, staff extends a group. Every actor
        // needs the ordinary diary read permission (093), so the narrow write
        // never becomes a read path of its own.
        return $user instanceof User
            && $user->can('diaries.view')
            && ($user->can('diaries.manage') || $user->can('diaries.extend_submission'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $limit = SubmissionWindow::maxOpenUntil()->toDateString();

        return [
            'diary_ids' => ['required', 'array', 'min:1', 'max:100'],
            'diary_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before_or_equal:'.$limit],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'diary_ids.required' => __('messages.validation.submission.diaries_required'),
            'diary_ids.min' => __('messages.validation.submission.diaries_required'),
            'diary_ids.max' => __('messages.validation.submission.diaries_max'),
            'until.required' => __('messages.validation.submission.until_required'),
            'until.after_or_equal' => __('messages.validation.submission.until_past'),
            'until.before_or_equal' => __('messages.validation.submission.too_long'),
            'reason.required' => __('messages.validation.submission.reason_required'),
            'reason.min' => __('messages.validation.submission.reason_min'),
            'reason.max' => __('messages.validation.submission.reason_max'),
        ];
    }
}
