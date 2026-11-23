<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\CancelAssignmentRequest;
use App\Http\Requests\Orders\StoreAssignmentRequest;
use App\Http\Requests\Orders\UpdateAssignmentRequest;
use App\Http\Resources\AssignmentResource;
use App\Models\Assignment;
use App\Models\User;
use App\Services\Assignments\AssignmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AssignmentController extends Controller
{
    /** @var list<string> */
    private const RELATIONS = ['order', 'student', 'institution', 'reviewers.user'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Assignment::class);

        $query = Assignment::query()->with(self::RELATIONS);

        foreach (['order_id', 'student_id'] as $filter) {
            $value = $request->integer("filter.{$filter}");
            if ($value > 0) {
                $query->where($filter, $value);
            }
        }

        $assignments = $query
            ->orderByDesc('id')
            ->paginate($request->integer('per_page') ?: 20);

        return AssignmentResource::collection($assignments);
    }

    public function store(StoreAssignmentRequest $request, AssignmentService $service): AssignmentResource
    {
        /** @var User $actor */
        $actor = $request->user();

        return new AssignmentResource($service->create($request->validated(), $actor));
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

    public function cancel(
        CancelAssignmentRequest $request,
        Assignment $assignment,
        AssignmentService $service,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        /** @var string $reason */
        $reason = $request->validated('reason');
        $service->cancel($assignment, $reason, $actor);

        return response()->noContent();
    }
}
