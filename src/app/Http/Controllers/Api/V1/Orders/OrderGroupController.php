<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\ReorderOrderItemsRequest;
use App\Http\Requests\Orders\StoreOrderGroupRequest;
use App\Http\Requests\Orders\UpdateOrderGroupRequest;
use App\Http\Resources\OrderGroupResource;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderSection;
use App\Models\User;
use App\Services\Orders\OrderCompositionService;
use App\Services\Orders\OrderValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OrderGroupController extends Controller
{
    public function store(
        StoreOrderGroupRequest $request,
        Order $order,
        OrderSection $section,
        OrderCompositionService $service,
        OrderValidationService $validation,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $group = $service->addGroup($order, $section, $request->validated(), $user);

        return (new OrderGroupResource(
            $group->load('group.program', 'students.student', 'students.tutor'),
        ))
            ->additional(['meta' => ['warnings' => $validation->warnings($order)]])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(
        UpdateOrderGroupRequest $request,
        Order $order,
        OrderSection $section,
        OrderGroup $group,
        OrderCompositionService $service,
    ): OrderGroupResource {
        /** @var User $user */
        $user = $request->user();

        return new OrderGroupResource(
            $service->updateGroup($order, $section, $group, $request->validated(), $user)
                ->load('group.program', 'students'),
        );
    }

    public function destroy(
        Request $request,
        Order $order,
        OrderSection $section,
        OrderGroup $group,
        OrderCompositionService $service,
    ): Response {
        $this->authorize('update', $order);

        /** @var User $user */
        $user = $request->user();

        $service->deleteGroup($order, $section, $group, $user);

        return response()->noContent();
    }

    public function reorder(
        ReorderOrderItemsRequest $request,
        Order $order,
        OrderSection $section,
        OrderCompositionService $service,
    ): Response {
        /** @var User $user */
        $user = $request->user();

        /** @var list<int> $ids */
        $ids = $request->validated('ids');
        $service->reorderGroups($order, $section, $ids, $user);

        return response()->noContent();
    }
}
