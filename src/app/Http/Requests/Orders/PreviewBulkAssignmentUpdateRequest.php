<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Http\Requests\Orders\Concerns\ValidatesBulkAssignmentUpdate;
use App\Models\Assignment;
use Illuminate\Foundation\Http\FormRequest;

class PreviewBulkAssignmentUpdateRequest extends FormRequest
{
    use ValidatesBulkAssignmentUpdate;

    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', Assignment::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->bulkUpdateRules();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return $this->bulkUpdateMessages();
    }
}
