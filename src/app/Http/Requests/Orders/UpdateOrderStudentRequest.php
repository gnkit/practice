<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderGroupStudent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOrderStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');
        $group = $this->route('group');
        $student = $this->route('studentRow');

        return $order instanceof Order
            && $group instanceof OrderGroup
            && $student instanceof OrderGroupStudent
            && (int) $student->order_group_id === (int) $group->getKey()
            && $group->section()->where('order_id', $order->getKey())->exists()
            && $this->user() !== null
            && $this->user()->can('update', $order);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'institution_id' => ['sometimes', 'required', 'integer', Rule::exists('institutions', 'id')],
            'place_label' => ['sometimes', 'required', 'string', 'max:1000'],
            'tutor_id' => ['sometimes', 'required', 'integer', Rule::exists('users', 'id')],
            'supervisor_label' => ['sometimes', 'required', 'string', 'max:500'],
        ];
    }
}
