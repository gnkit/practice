<?php

declare(strict_types=1);

namespace App\Http\Requests\Orders;

use App\Models\Order;
use App\Services\Orders\OrderApprovalRoute;
use Illuminate\Foundation\Http\FormRequest;

class ReturnOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order
            && $this->user() !== null
            && $this->user()->can('returnToDraft', $order)
            && app(OrderApprovalRoute::class)->actorAssignedToRound($this->user(), $order);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'comment' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'comment.required' => __('messages.orders.approval.comment_required'),
            'comment.min' => __('messages.orders.approval.comment_required'),
        ];
    }
}
