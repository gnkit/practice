<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && OrdersAccess::canManageOrders($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'number' => ['required', 'string', 'max:64', Rule::unique('orders', 'number')],
            'order_date' => ['required', 'date'],
            'faculty_id' => ['nullable', 'integer', 'exists:faculties,id'],
            'default_starts_on' => ['nullable', 'date'],
            'default_ends_on' => ['nullable', 'date', 'after_or_equal:default_starts_on'],
        ];
    }
}
