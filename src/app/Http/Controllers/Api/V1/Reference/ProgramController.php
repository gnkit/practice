<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reference;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reference\ReferenceIndexRequest;
use App\Http\Requests\Reference\StoreProgramRequest;
use App\Http\Requests\Reference\UpdateProgramRequest;
use App\Http\Resources\ProgramResource;
use App\Models\Program;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class ProgramController extends Controller
{
    public function index(ReferenceIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Program::class);

        $query = Program::query()->with(['department', 'programGroup']);

        $search = $request->string('q')->toString();
        if ($search !== '') {
            $query->whereAny(['name_ru', 'name_kk', 'name_en', 'code'], 'like', "%{$search}%");
        }

        $departmentId = $request->integer('filter.department_id');
        if ($departmentId > 0) {
            $query->where('department_id', $departmentId);
        }

        $programGroupId = $request->integer('filter.program_group_id');
        if ($programGroupId > 0) {
            $query->where('program_group_id', $programGroupId);
        }

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');
        $column = in_array($column, ['name_ru', 'code', 'created_at'], true) ? $column : 'name_ru';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $programs = $query
            ->orderBy($column, $direction)
            ->paginate($request->integer('per_page') ?: 20);

        return ProgramResource::collection($programs);
    }

    public function store(StoreProgramRequest $request): JsonResponse
    {
        $program = Program::query()->create($request->validated());
        $program->load(['department', 'programGroup']);

        return (new ProgramResource($program))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Program $program): ProgramResource
    {
        $this->authorize('view', $program);

        return new ProgramResource($program->load(['department', 'programGroup']));
    }

    public function update(UpdateProgramRequest $request, Program $program): ProgramResource
    {
        $program->update($request->validated());

        return new ProgramResource($program->refresh()->load(['department', 'programGroup']));
    }

    public function destroy(Program $program, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $program);

        if ($program->groups()->exists()) {
            return response()->json([
                'message' => __('messages.reference.program_in_use'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        if (User::query()->where('program_id', $program->id)->exists()) {
            return response()->json([
                'message' => __('messages.reference.program_has_users'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        $before = [
            'department_id' => $program->department_id,
            'code' => $program->code,
            'name_ru' => $program->name_ru,
        ];

        DB::transaction(function () use ($program, $audit, $before): void {
            $program->delete();

            $audit->log(request()->user(), 'program.deleted', $program, $before, []);
        });

        return response()->noContent();
    }
}
