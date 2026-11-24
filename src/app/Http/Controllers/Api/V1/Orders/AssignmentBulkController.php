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
        return response()->json($service->preview($request->validated()));
    }

    public function store(
        StoreBulkAssignmentRequest $request,
        BulkAssignmentService $service,
    ): JsonResponse {
        $data = $request->validated();
        $preview = $service->preview($data);

        if ($preview['summary']['warning'] > 0 && ! $request->boolean('confirm_overlaps')) {
            $warnings = array_values(array_filter(
                $preview['students'],
                static fn (array $row): bool => $row['status'] === 'warning',
            ));

            return response()->json([
                'message' => 'Есть пересечения по датам в других организациях. Подтвердите создание.',
                'code' => 'overlaps_require_confirmation',
                'warnings' => $warnings,
            ], Response::HTTP_CONFLICT);
        }

        /** @var User $actor */
        $actor = $request->user();

        return response()->json($service->create($data, $actor), Response::HTTP_CREATED);
    }
}
