<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\StoreAssignmentRequest;
use App\Http\Requests\Orders\UpdateAssignmentRequest;
use App\Http\Resources\AssignmentResource;
use App\Models\Assignment;
use App\Models\User;
use App\Services\Assignments\AssignmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AssignmentController extends Controller
{
    /** @var list<string> */
    private const RELATIONS = [
        'order',
        'student',
        'practiceType',
        'group',
        'institution',
        'reviewers.user',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Assignment::class);

        $query = Assignment::query()->with(self::RELATIONS);

        foreach (['order_id', 'student_id', 'group_id'] as $filter) {
            $value = $request->integer("filter.{$filter}");
            if ($value > 0) {
                $query->where($filter, $value);
            }
        }

        $status = $request->string('filter.status')->toString();
        if ($status !== '') {
            $query->where('status', $status);
        }

        $assignments = $query
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page') ?: 20);

        return AssignmentResource::collection($assignments);
    }

    public function store(StoreAssignmentRequest $request, AssignmentService $service): AssignmentResource
    {
        /** @var User $actor */
        $actor = $request->user();

        $assignment = $service->create($request->validated(), $actor);

        return new AssignmentResource($assignment);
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

        $assignment = $service->update($assignment, $request->validated(), $actor);

        return new AssignmentResource($assignment);
    }

    public function destroy(Assignment $assignment, AssignmentService $service, Request $request): AssignmentResource
    {
        $this->authorize('delete', $assignment);

        /** @var User $actor */
        $actor = $request->user();

        return new AssignmentResource($service->cancel($assignment, $actor));
    }
}
