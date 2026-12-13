<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Institution;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInstitutionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $institution = $this->route('institution');

        return $institution instanceof Institution
            && $this->user() !== null
            && $this->user()->can('orders.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $institution = $this->route('institution');
        $ignore = $institution instanceof Institution ? (int) $institution->getKey() : 0;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'bin' => ['nullable', 'digits:12', Rule::unique('institutions', 'bin')->ignore($ignore)],
            'region' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'contract_number' => ['sometimes', 'nullable', 'string', 'max:64'],
            'contract_starts_on' => ['sometimes', 'nullable', 'date'],
            'contract_ends_on' => ['sometimes', 'nullable', 'date', 'after_or_equal:contract_starts_on'],
            'quota' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
