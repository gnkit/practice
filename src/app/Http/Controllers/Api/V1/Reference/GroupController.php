<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reference;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reference\ReferenceIndexRequest;
use App\Http\Requests\Reference\StoreGroupRequest;
use App\Http\Requests\Reference\UpdateGroupRequest;
use App\Http\Resources\GroupResource;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class GroupController extends Controller
{
    public function index(ReferenceIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Group::class);

        $query = Group::query()->with('program');

        $search = $request->string('q')->toString();
        if ($search !== '') {
            $query->whereAny(['name_ru', 'name_kz', 'name_en', 'code'], 'like', "%{$search}%");
        }

        $programId = $request->integer('filter.program_id');
        if ($programId > 0) {
            $query->where('program_id', $programId);
        }

        $departmentId = $request->integer('filter.department_id');
        if ($departmentId > 0) {
            $query->whereHas(
                'program',
                fn (Builder $program) => $program->where('department_id', $departmentId),
            );
        }

        $facultyId = $request->integer('filter.faculty_id');
        if ($facultyId > 0) {
            $query->whereHas(
                'program.department',
                fn (Builder $department) => $department->where('faculty_id', $facultyId),
            );
        }

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');
        $column = in_array($column, ['name_ru', 'code', 'created_at'], true) ? $column : 'name_ru';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $groups = $query
            ->orderBy($column, $direction)
            ->paginate($request->integer('per_page') ?: 20);

        return GroupResource::collection($groups);
    }

    public function store(StoreGroupRequest $request): JsonResponse
    {
        $group = Group::query()->create($request->validated());
        $group->load('program');

        return (new GroupResource($group))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Group $group): GroupResource
    {
        $this->authorize('view', $group);

        return new GroupResource($group->load('program'));
    }

    public function update(UpdateGroupRequest $request, Group $group): GroupResource
    {
        $group->update($request->validated());

        return new GroupResource($group->refresh()->load('program'));
    }

    public function destroy(Group $group): Response|JsonResponse
    {
        $this->authorize('delete', $group);

        if (User::query()->where('group_id', $group->id)->exists()) {
            return response()->json([
                'message' => 'Нельзя удалить группу: в ней есть пользователи.',
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        $group->delete();

        return response()->noContent();
    }
}
