<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Exceptions\OverlapsRequireConfirmation;
use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\StoreAssignmentRequest;
use App\Http\Requests\Orders\UpdateAssignmentRequest;
use App\Http\Resources\AssignmentResource;
use App\Models\Assignment;
use App\Models\User;
use App\Services\Assignments\AssignmentService;
use App\Support\DataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AssignmentController extends Controller
{
    /** @var list<string> */
    private const RELATIONS = [
        'order',
        'student',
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

        $assignments = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return AssignmentResource::collection($assignments);
    }

    public function store(StoreAssignmentRequest $request, AssignmentService $service): AssignmentResource|JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            return new AssignmentResource($service->create($request->validated(), $actor));
        } catch (OverlapsRequireConfirmation $exception) {
            return response()->json([
                'message' => __('messages.orders.overlaps_confirmation'),
                'code' => 'overlaps_require_confirmation',
                'warnings' => $exception->warnings,
            ], Response::HTTP_CONFLICT);
        }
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
