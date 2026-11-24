<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\DiaryReviewer;
use Illuminate\Foundation\Http\FormRequest;

class RegradeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $reviewer = $this->route('reviewer');

        return $reviewer instanceof DiaryReviewer
            && $this->user() !== null
            && $this->user()->can('regrade', $reviewer);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'grade' => ['required', 'integer', 'between:0,100'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }
}
