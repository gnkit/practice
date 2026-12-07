<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\DiaryReviewer;
use Illuminate\Foundation\Http\FormRequest;

class RemoveDiaryReviewerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $reviewer = $this->route('reviewer');

        return $reviewer instanceof DiaryReviewer
            && $this->user() !== null
            && $this->user()->can('delete', $reviewer);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $published = $this->published();

        return [
            'reason' => $published
                ? ['required', 'string', 'min:5', 'max:500']
                : ['sometimes', 'nullable', 'string', 'min:5', 'max:500'],
            'confirm' => $published
                ? ['required', 'boolean', 'accepted']
                : ['sometimes', 'boolean'],
        ];
    }

    private function published(): bool
    {
        $reviewer = $this->route('reviewer');

        return $reviewer instanceof DiaryReviewer
            && $reviewer->diary?->final_grade !== null;
    }
}
