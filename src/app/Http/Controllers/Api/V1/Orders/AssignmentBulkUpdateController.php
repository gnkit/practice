<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\BulkAssignmentUpdateRequest;
use App\Http\Requests\Orders\PreviewBulkAssignmentUpdateRequest;
use App\Models\User;
use App\Services\Assignments\BulkAssignmentUpdateService;
use Illuminate\Http\JsonResponse;

class AssignmentBulkUpdateController extends Controller
{
    public function preview(
        PreviewBulkAssignmentUpdateRequest $request,
        BulkAssignmentUpdateService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json([
            'data' => $service->preview($request->validated(), $actor),
        ]);
    }

    public function store(
        BulkAssignmentUpdateRequest $request,
        BulkAssignmentUpdateService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        return response()->json([
            'data' => $service->apply($request->validated(), $actor),
        ]);
    }
}
