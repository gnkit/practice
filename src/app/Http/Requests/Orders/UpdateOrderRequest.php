<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Http\Requests\Orders\Concerns\ValidatesOrderPeriods;
use App\Models\Order;
use App\Support\OrdersAccess;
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
            && OrdersAccess::canManageOrders($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $order = $this->route('order');
        $ignore = $order instanceof Order ? (int) $order->getKey() : 0;

        return array_merge([
            'number' => ['sometimes', 'required', 'string', 'max:64', Rule::unique('orders', 'number')->ignore($ignore)],
        ], $this->periodsRules());
    }
}
