<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reference;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reference\ReferenceIndexRequest;
use App\Http\Requests\Reference\StoreGroupRequest;
use App\Http\Requests\Reference\UpdateGroupRequest;
use App\Http\Resources\GroupResource;
use App\Models\Group;
use App\Models\OrderGroup;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ReferenceDeletion;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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
        $pattern = SearchTerm::pattern($search);
        if ($pattern !== null) {
            $query->whereAny(['name_ru', 'name_kk', 'name_en', 'code'], 'like', $pattern);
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

    public function destroy(Group $group, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $group);

        $before = [
            'program_id' => $group->program_id,
            'code' => $group->code,
            'name_ru' => $group->name_ru,
            'course' => $group->course,
        ];

        $deleted = ReferenceDeletion::run(
            $group,
            request()->user(),
            $audit,
            'group.deleted',
            $before,
            static fn (Model $locked): bool => $locked instanceof Group
                && ! User::query()->where('group_id', $locked->id)->exists()
                && ! OrderGroup::query()->where('group_id', $locked->id)->exists(),
        );

        if (! $deleted) {
            return response()->json([
                'message' => __('messages.reference.group_in_use'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        return response()->noContent();
    }
}
