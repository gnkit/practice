<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Diary;
use Illuminate\Foundation\Http\FormRequest;

class ReviewerOptionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $diary = $this->route('diary');
        $user = $this->user();

        if (! $diary instanceof Diary || $user === null) {
            return false;
        }

        return $diary->final_grade === null
            ? $user->can('manageReviewers', $diary)
            : $user->can('correctReviewersAfterPublication', $diary);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:255'],
        ];
    }
}
