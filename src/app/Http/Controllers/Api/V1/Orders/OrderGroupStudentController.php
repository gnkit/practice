<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\BulkOrderStudentsRequest;
use App\Http\Requests\Orders\StoreOrderStudentRequest;
use App\Http\Requests\Orders\UpdateOrderStudentRequest;
use App\Http\Resources\OrderGroupStudentResource;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderGroupStudent;
use App\Models\User;
use App\Services\Orders\OrderCompositionService;
use App\Services\Orders\OrderValidationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OrderGroupStudentController extends Controller
{
    public function store(
        StoreOrderStudentRequest $request,
        Order $order,
        OrderGroup $group,
        OrderCompositionService $service,
        OrderValidationService $validation,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $row = $service->addStudent($order, $group, $request->validated(), $user);

        return (new OrderGroupStudentResource($row->load('student', 'tutor')))
            ->additional(['meta' => ['warnings' => $validation->warnings($order)]])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function bulk(
        BulkOrderStudentsRequest $request,
        Order $order,
        OrderGroup $group,
        OrderCompositionService $service,
        OrderValidationService $validation,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $blocks = $request->validated('blocks');

        if (is_array($blocks) && $blocks !== []) {
            /** @var list<array<string, mixed>> $blocks */
            $rows = $service->bulkAddStudentBlocks($order, $group, $blocks, $user);
        } else {
            $rows = $service->bulkAddStudents($order, $group, [
                'student_ids' => array_values(array_map('intval', (array) $request->validated('student_ids'))),
                'institution_id' => (int) $request->validated('institution_id'),
                'place_label' => (string) $request->validated('place_label'),
                'tutor_id' => (int) $request->validated('tutor_id'),
                'supervisor_label' => (string) $request->validated('supervisor_label'),
            ], $user);
        }

        return OrderGroupStudentResource::collection($rows)
            ->additional(['meta' => ['warnings' => $validation->warnings($order)]])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(
        UpdateOrderStudentRequest $request,
        Order $order,
        OrderGroup $group,
        OrderGroupStudent $studentRow,
        OrderCompositionService $service,
        OrderValidationService $validation,
    ): OrderGroupStudentResource {
        /** @var User $user */
        $user = $request->user();

        $row = $service->updateStudent($order, $group, $studentRow, $request->validated(), $user);

        return (new OrderGroupStudentResource($row->load('student', 'tutor')))
            ->additional(['meta' => ['warnings' => $validation->warnings($order)]]);
    }

    public function destroy(
        Request $request,
        Order $order,
        OrderGroup $group,
        OrderGroupStudent $studentRow,
        OrderCompositionService $service,
    ): Response {
        $this->authorize('update', $order);

        /** @var User $user */
        $user = $request->user();

        $service->deleteStudent($order, $group, $studentRow, $user);

        return response()->noContent();
    }
}
