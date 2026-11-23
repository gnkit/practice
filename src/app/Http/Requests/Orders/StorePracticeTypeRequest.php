<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;

class StorePracticeTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && OrdersAccess::canManageOrders($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name_ru' => ['required', 'string', 'max:255'],
            'name_kz' => ['nullable', 'string', 'max:255'],
            'name_en' => ['nullable', 'string', 'max:255'],
        ];
    }
}
