<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Assignment;
use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;

class CancelAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $assignment = $this->route('assignment');

        return $assignment instanceof Assignment
            && $this->user() !== null
            && OrdersAccess::canManageAssignments($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => 'Укажите причину отмены.',
            'reason.min' => 'Причина: минимум 5 символов.',
        ];
    }
}
