<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\PracticeType;
use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;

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
        return [
            'name_ru' => ['sometimes', 'required', 'string', 'max:255'],
            'name_kz' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
        ];
    }
}
