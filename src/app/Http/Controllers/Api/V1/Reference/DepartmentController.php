<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reference;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reference\ReferenceIndexRequest;
use App\Http\Requests\Reference\StoreDepartmentRequest;
use App\Http\Requests\Reference\UpdateDepartmentRequest;
use App\Http\Resources\DepartmentResource;
use App\Models\Department;
use App\Models\Order;
use App\Models\ProgramGroup;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ReferenceDeletion;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DepartmentController extends Controller
{
    public function index(ReferenceIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Department::class);

        $query = Department::query()->with('faculty');

        $search = $request->string('q')->toString();
        $pattern = SearchTerm::pattern($search);
        if ($pattern !== null) {
            $query->whereAny(['name_ru', 'name_kk', 'name_en'], 'like', $pattern);
        }

        $facultyId = $request->integer('filter.faculty_id');
        if ($facultyId > 0) {
            $query->where('faculty_id', $facultyId);
        }

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');
        $column = in_array($column, ['name_ru', 'created_at'], true) ? $column : 'name_ru';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $departments = $query
            ->orderBy($column, $direction)
            ->paginate($request->integer('per_page') ?: 20);

        return DepartmentResource::collection($departments);
    }

    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $department = Department::query()->create($request->validated());
        $department->load('faculty');

        return (new DepartmentResource($department))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Department $department): DepartmentResource
    {
        $this->authorize('view', $department);

        return new DepartmentResource($department->load('faculty'));
    }

    public function update(UpdateDepartmentRequest $request, Department $department): DepartmentResource
    {
        $department->update($request->validated());

        return new DepartmentResource($department->refresh()->load('faculty'));
    }

    public function destroy(Department $department, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $department);

        $before = [
            'faculty_id' => $department->faculty_id,
            'name_ru' => $department->name_ru,
        ];

        $deleted = ReferenceDeletion::run(
            $department,
            request()->user(),
            $audit,
            'department.deleted',
            $before,
            static fn (Model $locked): bool => $locked instanceof Department
                && ! $locked->programs()->exists()
                && ! ProgramGroup::query()->where('department_id', $locked->id)->exists()
                && ! User::query()->where('department_id', $locked->id)->exists()
                && ! Order::query()->where('department_id', $locked->id)->exists(),
        );

        if (! $deleted) {
            return response()->json([
                'message' => __('messages.reference.department_in_use'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        return response()->noContent();
    }
}
