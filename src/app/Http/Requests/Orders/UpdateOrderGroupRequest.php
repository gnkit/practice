<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderSection;
use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');
        $section = $this->route('section');
        $group = $this->route('group');

        return $order instanceof Order
            && $section instanceof OrderSection
            && $group instanceof OrderGroup
            && (int) $section->order_id === (int) $order->getKey()
            && (int) $group->order_section_id === (int) $section->getKey()
            && $this->user() !== null
            && $this->user()->can('update', $order);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'group_label' => ['sometimes', 'required', 'string', 'max:255'],
        ];
    }
}
