<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\InviteReviewerByIinRequest;
use App\Http\Requests\Orders\RegradeRequest;
use App\Http\Requests\Orders\StoreDiaryReviewerRequest;
use App\Http\Requests\Orders\UpdateGradeRequest;
use App\Http\Resources\DiaryReviewerResource;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Services\Grades\DiaryReviewerService;
use App\Services\Grades\ReviewerInviteService;
use App\Support\DiaryReviewerRoles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

        return new DiaryReviewerResource($service->add($diary, $reviewerUser, $actor));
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

        $role = DiaryReviewerRoles::forUser($user);
        $alreadyReviewer = $diary->reviewers()->where('user_id', $user->id)->exists();

        return response()->json([
            'data' => [
                'found' => true,
                'can_add' => $user->hasAnyRole(['subject_teacher', 'class_teacher']) && ! $alreadyReviewer,
                'already_reviewer' => $alreadyReviewer,
                'user' => [
                    'id' => $user->id,
                    'full_name' => $user->full_name,
                    'role' => $role,
                    'role_label' => DiaryReviewerRoles::label($role),
                ],
            ],
        ]);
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
        Request $request,
        DiaryReviewer $reviewer,
        DiaryReviewerService $service,
    ): Response {
        $this->authorize('delete', $reviewer);

        /** @var User $actor */
        $actor = $request->user();

        $service->remove($reviewer, $actor);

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
