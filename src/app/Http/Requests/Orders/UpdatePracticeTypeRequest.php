<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\PracticeType;
use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePracticeTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $practiceType = $this->route('practice_type');

        return $practiceType instanceof PracticeType
            && $this->user() !== null
            && OrdersAccess::canManageOrders($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $practiceType = $this->route('practice_type');
        $ignore = $practiceType instanceof PracticeType ? (int) $practiceType->getKey() : 0;

        return [
            'code' => ['sometimes', 'required', 'string', 'max:32', Rule::unique('practice_types', 'code')->ignore($ignore)],
            'name_ru' => ['sometimes', 'required', 'string', 'max:255'],
            'name_kz' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
