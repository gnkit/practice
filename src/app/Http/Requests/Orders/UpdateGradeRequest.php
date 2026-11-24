<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\DiaryReviewer;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGradeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $reviewer = $this->route('reviewer');

        return $reviewer instanceof DiaryReviewer
            && $this->user() !== null
            && $this->user()->can('grade', $reviewer);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'grade' => ['present', 'nullable', 'integer', 'between:0,100'],
        ];
    }
}
