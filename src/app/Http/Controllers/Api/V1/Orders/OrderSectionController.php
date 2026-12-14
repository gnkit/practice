<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\ReorderOrderItemsRequest;
use App\Http\Requests\Orders\StoreOrderSectionRequest;
use App\Http\Requests\Orders\UpdateOrderSectionRequest;
use App\Http\Resources\OrderSectionResource;
use App\Models\Order;
use App\Models\OrderSection;
use App\Models\User;
use App\Services\Orders\OrderCompositionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OrderSectionController extends Controller
{
    public function store(
        StoreOrderSectionRequest $request,
        Order $order,
        OrderCompositionService $service,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $section = $service->addSection($order, $request->validated(), $user);

        return (new OrderSectionResource($section->load('groups')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(
        UpdateOrderSectionRequest $request,
        Order $order,
        OrderSection $section,
        OrderCompositionService $service,
    ): OrderSectionResource {
        /** @var User $user */
        $user = $request->user();

        return new OrderSectionResource(
            $service->updateSection($order, $section, $request->validated(), $user)
                ->load('groups.group.program', 'groups.students.student', 'groups.students.tutor'),
        );
    }

    public function destroy(
        Request $request,
        Order $order,
        OrderSection $section,
        OrderCompositionService $service,
    ): Response {
        $this->authorize('update', $order);

        /** @var User $user */
        $user = $request->user();

        $service->deleteSection($order, $section, $user);

        return response()->noContent();
    }

    public function reorder(
        ReorderOrderItemsRequest $request,
        Order $order,
        OrderCompositionService $service,
    ): Response {
        /** @var User $user */
        $user = $request->user();

        /** @var list<int> $ids */
        $ids = $request->validated('ids');
        $service->reorderSections($order, $ids, $user);

        return response()->noContent();
    }
}
