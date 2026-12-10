<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Imports\PreviewImportRequest;
use App\Http\Resources\ImportBatchResource;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Imports\UserImportService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use RuntimeException;

class ImportController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ImportBatch::class);

        /** @var User $user */
        $user = $request->user();

        $batches = ImportBatch::query()
            ->with('creator')
            ->when(
                ! $user->can('users.view_all'),
                fn ($query) => $query->where('created_by', $user->id),
            )
            ->latest('id')
            ->paginate(20);

        return ImportBatchResource::collection($batches);
    }

    public function store(
        PreviewImportRequest $request,
        string $type,
        UserImportService $service,
    ): JsonResponse|ImportBatchResource {
        $actor = $request->user();
        abort_unless($actor instanceof User, Response::HTTP_FORBIDDEN);

        $file = $request->file('file');

        if ($file === null) {
            return response()->json([
                'message' => __('messages.common.file_missing'),
                'code' => 'file_missing',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $batch = $service->preview($type, $file, $actor);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'import_failed',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return (new ImportBatchResource($batch->load('creator')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Request $request, ImportBatch $batch): ImportBatchResource
    {
        $this->authorize('view', $batch);

        return new ImportBatchResource($batch->load('creator'));
    }

    public function commit(
        Request $request,
        ImportBatch $batch,
        UserImportService $service,
    ): ImportBatchResource|JsonResponse {
        $this->authorize('commit', $batch);

        $actor = $request->user();
        abort_unless($actor instanceof User, Response::HTTP_FORBIDDEN);

        try {
            $batch = $service->commit($batch, $actor);
        } catch (QueryException) {
            return response()->json([
                'message' => __('messages.imports.commit_failed'),
                'code' => 'import_commit_failed',
            ], Response::HTTP_CONFLICT);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => 'import_commit_failed',
            ], Response::HTTP_CONFLICT);
        }

        return new ImportBatchResource($batch->load('creator'));
    }
}
