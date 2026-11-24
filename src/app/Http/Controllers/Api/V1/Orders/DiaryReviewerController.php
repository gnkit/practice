<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\RegradeRequest;
use App\Http\Requests\Orders\StoreDiaryReviewerRequest;
use App\Http\Requests\Orders\UpdateGradeRequest;
use App\Http\Resources\DiaryReviewerResource;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Services\Grades\DiaryReviewerService;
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

        return new DiaryReviewerResource($service->add(
            $diary,
            $reviewerUser,
            (string) $request->validated('role'),
            $actor,
        ));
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
