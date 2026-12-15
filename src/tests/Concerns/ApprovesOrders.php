<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderApproval;
use App\Models\User;

trait ApprovesOrders
{
    /**
     * Puts an order into the signable state with a pending signer step for
     * the given actor (tests of sign validation and downstream gates).
     */
    protected function readyToSign(Order $order, User $signer, string $role = 'rector'): Order
    {
        $order->forceFill(['status' => OrderStatus::Approved])->save();

        OrderApproval::query()->create([
            'order_id' => $order->id,
            'round' => 1,
            'step' => 1,
            'role' => $role,
            'decision' => 'pending',
            'user_id' => $signer->id,
        ]);

        return $order->refresh();
    }
}
