<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInstitutionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && OrdersAccess::canManageOrders($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'bin' => ['nullable', 'digits:12', Rule::unique('institutions', 'bin')],
            'region' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
        ];
    }
}
