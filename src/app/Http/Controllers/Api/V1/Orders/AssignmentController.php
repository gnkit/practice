<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\StoreAssignmentRequest;
use App\Http\Requests\Orders\UpdateAssignmentRequest;
use App\Http\Resources\AssignmentResource;
use App\Models\Assignment;
use App\Models\User;
use App\Services\Assignments\AssignmentService;
use App\Support\DataScope;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AssignmentController extends Controller
{
    /** @var list<string> */
    private const RELATIONS = [
        'order',
        'student.group.program.department.faculty',
        'student.program.department.faculty',
        'student.department.faculty',
        'student.faculty',
        'institution',
        'tutor',
        'diary.weeks.schoolConfirmations',
        'diary.reviewers',
    ];

    use ResolvesPerPage;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Assignment::class);

        /** @var User $user */
        $user = $request->user();

        $query = Assignment::query()->with(self::RELATIONS);

        DataScope::applyToAssignments($query, $user);

        foreach (['order_id', 'student_id', 'institution_id', 'tutor_id'] as $filter) {
            $value = $request->integer("filter.{$filter}");
            if ($value > 0) {
                $query->where($filter, $value);
            }
        }

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        if (in_array($column, ['starts_on', 'ends_on'], true)) {
            // Period dates live on the diary, not the assignment.
            $query->leftJoin('diaries', 'diaries.assignment_id', '=', 'assignments.id')
                ->select('assignments.*')
                ->orderBy('diaries.'.$column, $direction)
                ->orderByDesc('assignments.id');
        } elseif ($column === 'created_at') {
            $query->orderBy('created_at', $direction)->orderByDesc('id');
        } else {
            $query->orderByDesc('id');
        }

        $assignments = $query->paginate($this->perPage($request));

        return AssignmentResource::collection($assignments);
    }

    public function store(StoreAssignmentRequest $request, AssignmentService $service): AssignmentResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return (new AssignmentResource($service->create($request->validated(), $actor)))
            ->additional(['meta' => ['warnings' => $service->warnings()]]);
    }

    public function show(Assignment $assignment): AssignmentResource
    {
        $this->authorize('view', $assignment);

        return new AssignmentResource($assignment->load(self::RELATIONS));
    }

    public function update(
        UpdateAssignmentRequest $request,
        Assignment $assignment,
        AssignmentService $service,
    ): AssignmentResource {
        /** @var User $actor */
        $actor = $request->user();

        return new AssignmentResource($service->update($assignment, $request->validated(), $actor));
    }

    public function destroy(
        Request $request,
        Assignment $assignment,
        AssignmentService $service,
    ): Response {
        $this->authorize('delete', $assignment);

        /** @var User $actor */
        $actor = $request->user();

        $service->delete($assignment, $actor);

        return response()->noContent();
    }
}
