<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Order;
use App\Support\DataScope;
use Illuminate\Foundation\Http\FormRequest;

class UploadOrderDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order
            && $this->user() !== null
            && $this->user()->can('orders.manage')
            && DataScope::canManageOrder($this->user(), $order);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:pdf,doc,docx', 'mimes:pdf,doc,docx', 'max:10240'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'file.extensions' => __('messages.validation.order.document_extensions'),
            'file.max' => __('messages.validation.file.too_large'),
        ];
    }
}
