<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Diary;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSchoolCharacteristicRequest extends FormRequest
{
    public function authorize(): bool
    {
        $diary = $this->route('diary');

        return $diary instanceof Diary
            && $this->user() !== null
            && $this->user()->can('manageSchoolCharacteristic', $diary);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'school_characteristic' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
