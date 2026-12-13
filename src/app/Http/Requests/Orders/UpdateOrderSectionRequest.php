<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Order;
use App\Models\OrderSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');
        $section = $this->route('section');

        return $order instanceof Order
            && $section instanceof OrderSection
            && (int) $section->order_id === (int) $order->getKey()
            && $this->user() !== null
            && $this->user()->can('update', $order);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $order = $this->route('order');
        $section = $this->route('section');
        $orderId = $order instanceof Order ? (int) $order->getKey() : 0;
        $ignore = $section instanceof OrderSection ? (int) $section->getKey() : 0;

        return [
            'number_label' => [
                'sometimes',
                'required',
                'string',
                'max:16',
                Rule::unique('order_sections', 'number_label')
                    ->where('order_id', $orderId)
                    ->ignore($ignore),
            ],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'starts_on' => ['sometimes', 'nullable', 'date'],
            'ends_on' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_on'],
        ];
    }
}
