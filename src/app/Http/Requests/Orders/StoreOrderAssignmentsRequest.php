<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Http\Requests\Orders\Concerns\ValidatesOrderAssignments;
use App\Models\Assignment;
use App\Models\Order;
use App\Support\DataScope;
use Illuminate\Foundation\Http\FormRequest;

class StoreOrderAssignmentsRequest extends FormRequest
{
    use ValidatesOrderAssignments;

    public function authorize(): bool
    {
        $user = $this->user();
        $order = $this->route('order');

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
