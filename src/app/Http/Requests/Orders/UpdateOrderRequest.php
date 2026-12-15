<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Enums\OrderType;
use App\Http\Requests\Orders\Concerns\ValidatesOrderPeriods;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderRequest extends FormRequest
{
    use ValidatesOrderPeriods;

    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order
            && $this->user() !== null
            && $this->user()->can('update', $order);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $order = $this->route('order');
        $ignore = $order instanceof Order ? (int) $order->getKey() : 0;
        $type = (string) $this->input('type', $order instanceof Order ? $order->type->value : OrderType::Direction->value);

        return array_merge([
            'type' => ['sometimes', Rule::enum(OrderType::class)],
            'practice_type_id' => ['nullable', 'integer', Rule::exists('practice_types', 'id')],
            'number' => ['sometimes', 'nullable', 'string', 'max:64', Rule::unique('orders', 'number')->ignore($ignore)],
            'registered_at' => ['sometimes', 'nullable', 'date'],
            'faculty_id' => ['sometimes', 'nullable', 'integer', Rule::exists('faculties', 'id')],
            'department_id' => ['sometimes', 'nullable', 'integer', Rule::exists('departments', 'id')],
            'academic_year' => ['sometimes', 'nullable', 'string', 'regex:/^\d{4}-\d{4}$/'],
            'semester' => ['sometimes', 'nullable', 'integer', Rule::in([1, 2])],
            'locale' => ['sometimes', Rule::in(['kk', 'ru'])],
            'title' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'preamble' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'basis' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'approval_route' => ['sometimes', 'nullable', 'array', 'max:5'],
            'approval_route.*' => ['array'],
            'approval_route.*.role' => ['required', 'string', Rule::in(array_column(config('orders.approval_route', []), 'role'))],
            'approval_route.*.user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'signatory_label' => ['sometimes', 'nullable', 'string', 'max:255'],
        ], $this->periodsRules());
    }
}
