<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Http\Requests\Orders\Concerns\ValidatesOrderAssignments;
use App\Models\Assignment;
use App\Models\Order;
use App\Support\DataScope;
use Illuminate\Foundation\Http\FormRequest;

class PreviewOrderAssignmentsRequest extends FormRequest
{
    use ValidatesOrderAssignments;

    public function authorize(): bool
    {
        $user = $this->user();
        $order = $this->route('order');

        // Scope runs before rules(): an out-of-scope actor must get 403, not
        // a 422 from the global `exists` rules.
        return $user !== null
            && $user->can('create', Assignment::class)
            && $order instanceof Order
            && DataScope::canViewOrder($user, $order);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->orderAssignmentRules();
    }
}
