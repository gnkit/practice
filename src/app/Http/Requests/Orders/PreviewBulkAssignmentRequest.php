<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Http\Requests\Orders\Concerns\ValidatesBulkAssignment;
use Illuminate\Foundation\Http\FormRequest;

class PreviewBulkAssignmentRequest extends FormRequest
{
    use ValidatesBulkAssignment;

    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('assignments.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->bulkRules();
    }
}
