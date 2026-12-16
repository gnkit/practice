<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\ImportBatchStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Imports\PreviewImportRequest;
use App\Http\Resources\ImportBatchResource;
use App\Jobs\ProcessImportJob;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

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
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, Response::HTTP_FORBIDDEN);

        $file = $request->file('file');

        // The FormRequest already requires a file; the guard narrows the type.
        abort_unless($file instanceof UploadedFile, Response::HTTP_UNPROCESSABLE_ENTITY);

        $path = $file->store('imports', 'local');

        if ($path === false) {
            return response()->json([
                'message' => __('messages.common.file_save_failed'),
                'code' => 'import_failed',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        /** @var ImportBatch $batch */
        $batch = ImportBatch::query()->create([
            'type' => $type,
            'file_name' => $file->getClientOriginalName(),
            'file_path' => $path,
            'status' => ImportBatchStatus::Queued,
            'created_by' => $actor->id,
        ]);

        ProcessImportJob::dispatch($batch->id, $actor->id, 'preview');

        $batch->refresh();

        if ($batch->status === ImportBatchStatus::Failed) {
            return response()->json([
                'message' => $batch->error,
                'code' => 'import_failed',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return (new ImportBatchResource($batch->load('creator')))
            ->withRows()
            ->response()
            ->setStatusCode(
                $batch->status === ImportBatchStatus::Previewed
                    ? Response::HTTP_CREATED
                    : Response::HTTP_ACCEPTED,
            );
    }

    public function show(Request $request, ImportBatch $batch): ImportBatchResource
    {
        $this->authorize('view', $batch);

        return (new ImportBatchResource($batch->load('creator')))->withRows();
    }

    public function commit(
        Request $request,
        ImportBatch $batch,
    ): ImportBatchResource|JsonResponse {
        $this->authorize('commit', $batch);

        $actor = $request->user();
        abort_unless($actor instanceof User, Response::HTTP_FORBIDDEN);

        if ($batch->status === ImportBatchStatus::Committed) {
            return new ImportBatchResource($batch->load('creator'));
        }

        if ($batch->status === ImportBatchStatus::Processing) {
            $staleBefore = now()->subMinutes((int) config('imports.processing_timeout_minutes'));

            if ($batch->updated_at === null || $batch->updated_at->gt($staleBefore)) {
                return response()->json([
                    'message' => __('messages.imports.commit_in_progress'),
                    'code' => 'import_commit_failed',
                ], Response::HTTP_CONFLICT);
            }
        } elseif ($batch->status !== ImportBatchStatus::Previewed) {
            $resumableCommitFailure = $batch->status === ImportBatchStatus::Failed
                && $batch->rows !== null
                && $batch->preview_hash !== null;

            if (! $resumableCommitFailure) {
                return response()->json([
                    'message' => __('messages.imports.commit_not_ready'),
                    'code' => 'import_commit_failed',
                ], Response::HTTP_CONFLICT);
            }
        }

        try {
            ProcessImportJob::dispatch($batch->id, $actor->id, 'commit');
        } catch (\Throwable $exception) {
            $batch->refresh();

            Log::error('Import commit dispatch failed', [
                'batch_id' => $batch->id,
                'error' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => __('messages.imports.commit_failed'),
                'code' => 'import_commit_failed',
            ], Response::HTTP_CONFLICT);
        }

        $batch->refresh();

        if ($batch->status === ImportBatchStatus::Failed) {
            return response()->json([
                'message' => $batch->error,
                'code' => 'import_commit_failed',
            ], Response::HTTP_CONFLICT);
        }

        return (new ImportBatchResource($batch->load('creator')))
            ->response()
            ->setStatusCode(
                $batch->status === ImportBatchStatus::Committed
                    ? Response::HTTP_OK
                    : Response::HTTP_ACCEPTED,
            );
    }
}
