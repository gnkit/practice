<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInstitutionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('orders.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'bin' => ['nullable', 'digits:12', Rule::unique('institutions', 'bin')],
            'region' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'contract_number' => ['nullable', 'string', 'max:64'],
            'contract_starts_on' => ['nullable', 'date'],
            'contract_ends_on' => ['nullable', 'date', 'after_or_equal:contract_starts_on'],
            'quota' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
