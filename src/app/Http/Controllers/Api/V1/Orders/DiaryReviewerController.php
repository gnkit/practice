<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Enums\DiaryReviewerKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\InviteReviewerByIinRequest;
use App\Http\Requests\Orders\RegradeRequest;
use App\Http\Requests\Orders\RemoveDiaryReviewerRequest;
use App\Http\Requests\Orders\ReviewerOptionsRequest;
use App\Http\Requests\Orders\StoreDiaryReviewerRequest;
use App\Http\Requests\Orders\UpdateGradeRequest;
use App\Http\Resources\DiaryReviewerResource;
use App\Http\Resources\ReviewerOptionResource;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Services\Grades\DiaryReviewerService;
use App\Services\Grades\ReviewerInviteService;
use App\Support\Rbac\RoleCompatibility;
use App\Support\SearchTerm;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DiaryReviewerController extends Controller
{
    public function store(
        StoreDiaryReviewerRequest $request,
        Diary $diary,
        DiaryReviewerService $service,
    ): DiaryReviewerResource {
        /** @var User $reviewerUser */
        $reviewerUser = User::query()->findOrFail((int) $request->validated('user_id'));

        /** @var User $actor */
        $actor = $request->user();

        $reason = $request->validated('reason');
        $confirm = $request->validated('confirm');

        return new DiaryReviewerResource($service->add(
            $diary,
            $reviewerUser,
            $actor,
            $reason === null ? null : (string) $reason,
            (bool) $confirm,
        ));
    }

    public function options(
        ReviewerOptionsRequest $request,
        Diary $diary,
    ): AnonymousResourceCollection {
        $search = $request->string('q')->trim()->toString();
        $pattern = SearchTerm::pattern($search);

        $users = User::query()
            ->role('external_reviewer')
            ->where('status', 'active')
            ->whereNotIn('id', $diary->reviewers()->select('user_id'))
            ->when($pattern !== null, fn ($query) => $query->whereAny(
                ['last_name', 'first_name', 'middle_name', 'iin'],
                'like',
                $pattern,
            ))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->limit(20)
            ->get();

        return ReviewerOptionResource::collection($users);
    }

    public function lookup(Request $request, Diary $diary): JsonResponse
    {
        $this->authorize('inviteReviewer', $diary);

        $iin = $request->string('iin')->toString();

        if (preg_match('/^\d{12}$/', $iin) !== 1) {
            return response()->json([
                'message' => __('messages.common.invalid_iin'),
                'code' => 'invalid_iin',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        /** @var User|null $user */
        $user = User::query()->where('iin', $iin)->first();

        if ($user === null) {
            return response()->json(['data' => ['found' => false]]);
        }

        $alreadyReviewer = $diary->reviewers()->where('user_id', $user->id)->exists();
        $canAdd = RoleCompatibility::isPureExternal($user) && ! $alreadyReviewer;

        $payload = [
            'found' => true,
            'can_add' => $canAdd,
            'already_reviewer' => $alreadyReviewer,
        ];

        // Names are only disclosed for accounts that can actually be added as
        // an external reviewer; staff/student/blocked accounts stay anonymous.
        if ($canAdd) {
            $payload['user'] = [
                'id' => $user->id,
                'full_name' => $user->full_name,
                'role' => DiaryReviewerKind::External->value,
                'role_label' => DiaryReviewerKind::External->label(),
            ];
        }

        return response()->json(['data' => $payload]);
    }

    public function inviteByIin(
        InviteReviewerByIinRequest $request,
        Diary $diary,
        ReviewerInviteService $service,
    ): JsonResponse {
        /** @var User $actor */
        $actor = $request->user();

        $result = $service->inviteByIin($diary, $request->validated(), $actor);

        return (new DiaryReviewerResource($result['reviewer']))
            ->additional(['meta' => ['delivery' => $result['delivery']]])
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(
        UpdateGradeRequest $request,
        DiaryReviewer $reviewer,
        DiaryReviewerService $service,
    ): DiaryReviewerResource {
        /** @var User $actor */
        $actor = $request->user();

        $grade = $request->validated('grade');

        return new DiaryReviewerResource($service->grade(
            $reviewer,
            $grade === null ? null : (int) $grade,
            $actor,
        ));
    }

    public function destroy(
        RemoveDiaryReviewerRequest $request,
        DiaryReviewer $reviewer,
        DiaryReviewerService $service,
    ): Response {
        /** @var User $actor */
        $actor = $request->user();

        $reason = $request->validated('reason');
        $confirm = $request->validated('confirm');

        $service->remove(
            $reviewer,
            $actor,
            $reason === null ? null : (string) $reason,
            (bool) $confirm,
        );

        return response()->noContent();
    }

    public function regrade(
        RegradeRequest $request,
        DiaryReviewer $reviewer,
        DiaryReviewerService $service,
    ): DiaryReviewerResource {
        /** @var User $actor */
        $actor = $request->user();

        return new DiaryReviewerResource($service->regrade(
            $reviewer,
            (int) $request->validated('grade'),
            (string) $request->validated('reason'),
            $actor,
        ));
    }
}
