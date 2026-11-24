<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\DiaryWeek;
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
        return [
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }
}
