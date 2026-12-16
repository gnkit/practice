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
        $storedStart = $section instanceof OrderSection ? $section->starts_on?->toDateString() : null;
        $storedEnd = $section instanceof OrderSection ? $section->ends_on?->toDateString() : null;

        $startProvided = $this->has('starts_on') && is_string($this->input('starts_on'));
        $endProvided = $this->has('ends_on') && is_string($this->input('ends_on'));
        $start = $startProvided ? $this->input('starts_on') : $storedStart;
        $end = $endProvided ? $this->input('ends_on') : $storedEnd;

        $startRules = ['sometimes', 'nullable', 'date'];
        if ($startProvided && $end !== null && $start !== null) {
            $startRules[] = Rule::date()->beforeOrEqual($end);
        }

        $endRules = ['sometimes', 'nullable', 'date'];
        if ($start !== null) {
            $endRules[] = Rule::date()->afterOrEqual($start);
        }

        return [
            'number_label' => [
                'sometimes',
                'nullable',
                'string',
                'max:16',
                Rule::unique('order_sections', 'number_label')
                    ->where('order_id', $orderId)
                    ->ignore($ignore),
            ],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'starts_on' => $startRules,
            'ends_on' => $endRules,
        ];
    }
}
