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

    /**
     * Spec 123: a group is created from one or more blocks. Each block
     * distributes a disjoint subset of students to one main place
     * (`institution_id`, copied into placements) and one tutor; extra
     * places only enter the printed `place_label` snapshot.
     *
     * @return array<string, mixed>
     */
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
            'blocks' => ['required', 'array', 'min:1', 'max:50'],
            'blocks.*.student_ids' => ['required', 'array', 'min:1', 'max:1000'],
            'blocks.*.student_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')],
            'blocks.*.institution_id' => ['required', 'integer', Rule::exists('institutions', 'id')],
            'blocks.*.extra_institution_ids' => ['nullable', 'array'],
            'blocks.*.extra_institution_ids.*' => ['integer', 'distinct', Rule::exists('institutions', 'id')],
            'blocks.*.place_label' => ['required', 'string', 'max:1000'],
            'blocks.*.tutor_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'blocks.*.supervisor_label' => ['required', 'string', 'max:500'],
        ];
    }
}
