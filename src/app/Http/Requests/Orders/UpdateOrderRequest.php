<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Order;
use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order
            && $this->user() !== null
            && OrdersAccess::canManageOrders($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $order = $this->route('order');
        $ignore = $order instanceof Order ? (int) $order->getKey() : 0;

        return [
            'number' => ['sometimes', 'required', 'string', 'max:64', Rule::unique('orders', 'number')->ignore($ignore)],
            'order_date' => ['sometimes', 'required', 'date'],
            'faculty_id' => ['nullable', 'integer', 'exists:faculties,id'],
            'default_starts_on' => ['nullable', 'date'],
            'default_ends_on' => ['nullable', 'date', 'after_or_equal:default_starts_on'],
        ];
    }
}
