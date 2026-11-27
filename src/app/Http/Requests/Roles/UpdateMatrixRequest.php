<?php

declare(strict_types=1);

namespace App\Http\Requests\Roles;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMatrixRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('updateMatrix', Role::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'matrix' => ['required', 'array', 'min:1'],
            'matrix.*' => ['array'],
            'matrix.*.*' => ['string', Rule::exists('permissions', 'name')],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'matrix.required' => __('messages.validation.role.matrix_required'),
            'matrix.*.*.exists' => __('messages.validation.role.permission_unknown'),
        ];
    }
}
