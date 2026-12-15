<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Enums\OrderType;
use App\Http\Requests\Orders\Concerns\ValidatesOrderPeriods;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    use ValidatesOrderPeriods;

    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('orders.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge([
            'type' => ['sometimes', Rule::enum(OrderType::class)],
            'practice_type_id' => ['nullable', 'integer', Rule::exists('practice_types', 'id')],
            'number' => ['nullable', 'string', 'max:64', Rule::unique('orders', 'number')],
            'registered_at' => ['nullable', 'date'],
            'faculty_id' => ['nullable', 'integer', Rule::exists('faculties', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')],
            'academic_year' => [
                'nullable',
                'string',
                'regex:/^\d{4}-\d{4}$/',
                Rule::requiredIf(fn (): bool => $this->filled('type')),
            ],
            'semester' => ['nullable', 'integer', Rule::in([1, 2])],
            'locale' => ['sometimes', Rule::in(['kk', 'ru'])],
            'title' => [
                'nullable',
                'string',
                'max:5000',
                Rule::requiredIf(fn (): bool => $this->filled('type')),
            ],
            'preamble' => [
                'nullable',
                'string',
                'max:10000',
                Rule::requiredIf(fn (): bool => $this->filled('type')),
            ],
            'basis' => ['nullable', 'string', 'max:5000'],
            'approval_route' => ['sometimes', 'nullable', 'array', 'max:5'],
            'approval_route.*' => ['array'],
            'approval_route.*.role' => ['required', 'string', Rule::in(array_column(config('orders.approval_route', []), 'role'))],
            'approval_route.*.user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'signatory_label' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(fn (): bool => $this->filled('type')),
            ],
        ], $this->periodsRules());
    }
}
