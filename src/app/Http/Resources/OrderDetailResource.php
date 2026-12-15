<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Order;
use App\Models\User;
use App\Services\Orders\OrderApprovalRoute;
use Illuminate\Http\Request;

/** @mixin Order */
class OrderDetailResource extends OrderResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Order $order */
        $order = $this->resource;

        return array_merge(parent::toArray($request), [
            'approval_route' => $this->approvalRouteWithNames($order),
            'preamble' => $order->preamble,
            'basis' => $order->basis,
            'signatory_label' => $order->signatory_label,
            'sections' => OrderSectionResource::collection($this->whenLoaded('sections')),
            'approvals' => OrderApprovalResource::collection($this->whenLoaded('approvals')),
        ]);
    }

    /**
     * @return list<array{role: string, user_id: int|null, user_name: string|null}>
     */
    private function approvalRouteWithNames(Order $order): array
    {
        $route = app(OrderApprovalRoute::class)->effectiveRoute($order);

        if ($route === []) {
            return [];
        }

        $ids = array_values(array_filter(array_map(
            static fn (array $step): ?int => isset($step['user_id']) ? (int) $step['user_id'] : null,
            $route,
        )));
        $users = $ids === []
            ? collect()
            : User::query()->whereIn('id', $ids)->get()->keyBy('id');

        return array_map(static function (array $step) use ($users): array {
            $userId = isset($step['user_id']) ? (int) $step['user_id'] : null;
            $user = $userId !== null ? $users->get($userId) : null;

            return [
                'role' => (string) $step['role'],
                'user_id' => $userId,
                'user_name' => $user?->full_name,
            ];
        }, array_values($route));
    }
}
