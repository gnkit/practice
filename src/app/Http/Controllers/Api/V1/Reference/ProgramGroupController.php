<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reference;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reference\ReferenceIndexRequest;
use App\Http\Requests\Reference\StoreProgramGroupRequest;
use App\Http\Requests\Reference\UpdateProgramGroupRequest;
use App\Http\Resources\ProgramGroupResource;
use App\Models\ProgramGroup;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ProgramGroupController extends Controller
{
    public function index(ReferenceIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ProgramGroup::class);

        $query = ProgramGroup::query()->with('department');

        $search = $request->string('q')->toString();
        if ($search !== '') {
            $query->whereAny(['name_ru', 'name_kk', 'name_en', 'code'], 'like', "%{$search}%");
        }

        $departmentId = $request->integer('filter.department_id');
        if ($departmentId > 0) {
            $query->where('department_id', $departmentId);
        }

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');
        $column = in_array($column, ['name_ru', 'code', 'created_at'], true) ? $column : 'name_ru';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $programGroups = $query
            ->orderBy($column, $direction)
            ->paginate($request->integer('per_page') ?: 20);

        return ProgramGroupResource::collection($programGroups);
    }

    public function store(StoreProgramGroupRequest $request): JsonResponse
    {
        $programGroup = ProgramGroup::query()->create($request->validated());
        $programGroup->load('department');

        return (new ProgramGroupResource($programGroup))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(ProgramGroup $programGroup): ProgramGroupResource
    {
        $this->authorize('view', $programGroup);

        return new ProgramGroupResource($programGroup->load('department'));
    }

    public function update(
        UpdateProgramGroupRequest $request,
        ProgramGroup $programGroup,
    ): ProgramGroupResource {
        $programGroup->update($request->validated());

        return new ProgramGroupResource($programGroup->refresh()->load('department'));
    }

    public function destroy(ProgramGroup $programGroup, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $programGroup);

        if ($programGroup->programs()->exists()) {
            return response()->json([
                'message' => __('messages.reference.program_group_in_use'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        if (User::query()->where('program_group_id', $programGroup->id)->exists()) {
            return response()->json([
                'message' => __('messages.reference.program_group_has_users'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        $before = [
            'code' => $programGroup->code,
            'name_ru' => $programGroup->name_ru,
        ];

        DB::transaction(function () use ($programGroup, $audit, $before): void {
            $programGroup->delete();

            $audit->log(request()->user(), 'program_group.deleted', $programGroup, $before, []);
        });

        return response()->noContent();
    }
}
