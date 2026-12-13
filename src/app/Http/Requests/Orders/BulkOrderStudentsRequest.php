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

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'student_ids' => ['required', 'array', 'min:1', 'max:1000'],
            'student_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')],
            'institution_id' => ['nullable', 'integer', Rule::exists('institutions', 'id')],
            'place_label' => ['required', 'string', 'max:1000'],
            'tutor_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'supervisor_label' => ['required', 'string', 'max:500'],
        ];
    }
}
