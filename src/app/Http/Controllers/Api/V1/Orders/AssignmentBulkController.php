<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\PreviewBulkAssignmentRequest;
use App\Http\Requests\Orders\StoreBulkAssignmentRequest;
use App\Models\User;
use App\Services\Assignments\BulkAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class AssignmentBulkController extends Controller
{
    public function preview(
        PreviewBulkAssignmentRequest $request,
        BulkAssignmentService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json([
            'data' => $service->preview($request->validated(), $actor),
        ]);
    }

    public function store(
        StoreBulkAssignmentRequest $request,
        BulkAssignmentService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $result = $service->create($request->validated(), $actor);

        return response()->json(['data' => $result], Response::HTTP_CREATED);
    }
}
