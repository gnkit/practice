<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Http\Requests\Orders\Concerns\ValidatesBulkAssignment;
use App\Support\OrdersAccess;
use Illuminate\Foundation\Http\FormRequest;

class StoreBulkAssignmentRequest extends FormRequest
{
    use ValidatesBulkAssignment;

    public function authorize(): bool
    {
        return $this->user() !== null && OrdersAccess::canManageAssignments($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge($this->bulkRules(), [
            'confirm_overlaps' => ['nullable', 'boolean'],
        ]);
    }
}
