<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\DiaryWeek;
use Illuminate\Foundation\Http\FormRequest;

class UploadAttachmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $week = $this->route('week');

        return $week instanceof DiaryWeek
            && $this->user() !== null
            && $this->user()->can('upload', $week);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:10240',
                'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,zip',
            ],
            'type' => ['required', 'string', 'in:task,report,explanation'],
        ];
    }
}
