<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePracticeTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && OrdersAccess::canManageOrders($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32', Rule::unique('practice_types', 'code')],
            'name_ru' => ['required', 'string', 'max:255'],
            'name_kz' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
