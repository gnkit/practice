<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Exceptions\OverlapsRequireConfirmation;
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
        return response()->json([
            'data' => $service->preview($request->validated()),
        ]);
    }

    public function store(
        StoreBulkAssignmentRequest $request,
        BulkAssignmentService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $result = $service->create(
                $request->validated(),
                $actor,
                $request->boolean('confirm_overlaps'),
            );
        } catch (OverlapsRequireConfirmation $exception) {
            return response()->json([
                'message' => 'Есть пересечения по датам в других организациях. Подтвердите создание.',
                'code' => 'overlaps_require_confirmation',
                'warnings' => $exception->warnings,
            ], Response::HTTP_CONFLICT);
        }

        return response()->json(['data' => $result], Response::HTTP_CREATED);
    }
}
