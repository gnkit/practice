<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\PreviewOrderAssignmentsRequest;
use App\Http\Requests\Orders\StoreOrderAssignmentsRequest;
use App\Models\Order;
use App\Models\User;
use App\Services\Assignments\OrderAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class OrderAssignmentController extends Controller
{
    public function preview(
        PreviewOrderAssignmentsRequest $request,
        Order $order,
        OrderAssignmentService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json([
            'data' => $service->plan($order, $request->validated(), $actor),
        ]);
    }

    public function store(
        StoreOrderAssignmentsRequest $request,
        Order $order,
        OrderAssignmentService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json(
            ['data' => $service->create($order, $request->validated(), $actor)],
            Response::HTTP_CREATED,
        );
    }
}
