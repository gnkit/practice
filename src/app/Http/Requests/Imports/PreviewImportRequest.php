<?php

declare(strict_types=1);

namespace App\Http\Requests\Imports;

use App\Support\ImportAccess;
use Illuminate\Foundation\Http\FormRequest;

class PreviewImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ImportAccess::canManage($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // Validation is by extension: PHP's MIME guesser reports plain
            // text for CSV, so `mimes:csv` rejects valid files. Content is
            // still parsed by PhpSpreadsheet, which fails closed.
            'file' => [
                'required',
                'file',
                'extensions:xls,xlsx,csv',
                'max:10240',
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => __('messages.validation.import.file_required'),
            'file.extensions' => __('messages.validation.import.file_extensions'),
            'file.max' => __('messages.validation.file.too_large'),
        ];
    }
}
