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

        $storedStart = $institution instanceof Institution
            ? $institution->contract_starts_on?->toDateString()
            : null;
        $storedEnd = $institution instanceof Institution
            ? $institution->contract_ends_on?->toDateString()
            : null;

        $startProvided = $this->has('contract_starts_on') && is_string($this->input('contract_starts_on'));
        $endProvided = $this->has('contract_ends_on') && is_string($this->input('contract_ends_on'));

        $startInput = $this->input('contract_starts_on');
        $start = $startProvided
            ? (is_string($startInput) && $startInput !== '' ? $startInput : null)
            : $storedStart;

        $startRules = ['sometimes', 'nullable', 'date'];
        if ($startProvided && ! $endProvided && $storedEnd !== null && $start !== null) {
            $startRules[] = Rule::date()->beforeOrEqual($storedEnd);
        }

        $endRules = ['sometimes', 'nullable', 'date'];
        if ($start !== null) {
            $endRules[] = Rule::date()->afterOrEqual($start);
        }

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'bin' => ['nullable', 'digits:12', Rule::unique('institutions', 'bin')->ignore($ignore)],
            'region' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'contract_number' => ['sometimes', 'nullable', 'string', 'max:64'],
            'contract_starts_on' => $startRules,
            'contract_ends_on' => $endRules,
            'quota' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:65535'],
        ];
    }
}
