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
                // CSV is reported as text/plain by PHP's MIME guesser, so the
                // text fallback is required for genuine CSV uploads.
                'mimetypes:application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream,text/csv,text/plain,application/csv,text/x-csv',
                'max:'.(int) config('imports.max_upload_kb'),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.required' => __('messages.validation.import.file_required'),
            'file.extensions' => __('messages.validation.import.file_extensions'),
            'file.mimetypes' => __('messages.validation.import.file_extensions'),
            'file.max' => __('messages.validation.file.too_large'),
        ];
    }
}
