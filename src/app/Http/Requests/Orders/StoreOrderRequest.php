<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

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
            'number' => ['required', 'string', 'max:64', Rule::unique('orders', 'number')],
        ], $this->periodsRules());
    }
}
