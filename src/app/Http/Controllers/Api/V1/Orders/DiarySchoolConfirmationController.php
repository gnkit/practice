<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\UpsertSchoolConfirmationRequest;
use App\Http\Resources\DiaryWeekResource;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\Diaries\DiarySchoolConfirmationService;
use Illuminate\Http\Request;

class DiarySchoolConfirmationController extends Controller
{
    public function update(
        UpsertSchoolConfirmationRequest $request,
        DiaryWeek $week,
        DiarySchoolConfirmationService $service,
    ): DiaryWeekResource {
        /** @var User $actor */
        $actor = $request->user();

        $comment = $request->validated('comment');

        return new DiaryWeekResource(
            $service->update($week, $comment === null ? null : (string) $comment, $actor),
        );
    }

    public function destroy(
        Request $request,
        DiaryWeek $week,
        DiarySchoolConfirmationService $service,
    ): DiaryWeekResource {
        $this->authorize('manageSchoolConfirmation', $week);

        /** @var User $actor */
        $actor = $request->user();

        return new DiaryWeekResource($service->remove($week, $actor));
    }
}
