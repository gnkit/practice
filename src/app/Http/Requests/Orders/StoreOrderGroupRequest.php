<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Order;
use App\Models\OrderSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderGroupRequest extends FormRequest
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
        $section = $this->route('section');
        $sectionId = $section instanceof OrderSection ? (int) $section->getKey() : 0;

        return [
            'group_id' => [
                'required',
                'integer',
                Rule::exists('groups', 'id'),
                Rule::unique('order_groups', 'group_id')->where('order_section_id', $sectionId),
            ],
            'group_label' => ['nullable', 'string', 'max:255'],
            'student_ids' => ['sometimes', 'array', 'min:1', 'max:1000'],
            'student_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')],
            'place_label' => ['required_with:student_ids', 'nullable', 'string', 'max:1000'],
            'supervisor_label' => ['required_with:student_ids', 'nullable', 'string', 'max:500'],
            'institution_id' => ['nullable', 'integer', Rule::exists('institutions', 'id')],
            'tutor_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ];
    }
}
