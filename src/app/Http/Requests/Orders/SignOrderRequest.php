<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Order;
use App\Services\Orders\OrderApprovalRoute;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SignOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order
            && $this->user() !== null
            && $this->user()->can('sign', $order)
            && app(OrderApprovalRoute::class)->actorCanSignPending($this->user(), $order);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $order = $this->route('order');
        $ignore = $order instanceof Order ? (int) $order->getKey() : 0;

        return [
            'number' => [
                'required',
                'string',
                'max:64',
                Rule::unique('orders', 'number')->ignore($ignore),
            ],
            'registered_at' => ['required', 'date'],
        ];
    }
}
