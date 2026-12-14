<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderSectionRequest extends FormRequest
{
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
        $orderId = $order instanceof Order ? (int) $order->getKey() : 0;

        return [
            'number_label' => [
                'nullable',
                'string',
                'max:16',
                Rule::unique('order_sections', 'number_label')->where('order_id', $orderId),
            ],
            'body' => ['nullable', 'string', 'max:20000'],
            'starts_on' => ['nullable', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ];
    }
}
