<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Order;
use App\Models\OrderGroup;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkOrderStudentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');
        $group = $this->route('group');

        return $order instanceof Order
            && $group instanceof OrderGroup
            && $group->section()->where('order_id', $order->getKey())->exists()
            && $this->user() !== null
            && $this->user()->can('update', $order);
    }

    /**
     * Two shapes are accepted: the legacy single-place bulk
     * (`student_ids` + shared place/tutor) and the block shape used by the
     * group card to append students to an existing group atomically.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'student_ids' => ['required_without:blocks', 'array', 'min:1', 'max:1000'],
            'student_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')],
            'institution_id' => [
                'required_without:blocks',
                'nullable',
                'integer',
                Rule::exists('institutions', 'id'),
            ],
            'place_label' => ['required_without:blocks', 'nullable', 'string', 'max:1000'],
            'tutor_id' => [
                'required_without:blocks',
                'nullable',
                'integer',
                Rule::exists('users', 'id'),
            ],
            'supervisor_label' => ['required_without:blocks', 'nullable', 'string', 'max:500'],

            'blocks' => ['required_without:student_ids', 'array', 'min:1', 'max:50'],
            'blocks.*.student_ids' => ['required', 'array', 'min:1', 'max:1000'],
            'blocks.*.student_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')],
            'blocks.*.institution_id' => ['required', 'integer', Rule::exists('institutions', 'id')],
            'blocks.*.extra_institution_ids' => ['nullable', 'array'],
            'blocks.*.extra_institution_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('institutions', 'id'),
            ],
            'blocks.*.place_label' => ['required', 'string', 'max:1000'],
            'blocks.*.tutor_id' => ['required', 'integer', Rule::exists('users', 'id')],
            'blocks.*.supervisor_label' => ['required', 'string', 'max:500'],
        ];
    }
}
