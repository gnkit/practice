<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\UpsertWeekConfirmationRequest;
use App\Http\Resources\DiaryWeekResource;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\Diaries\DiaryWeekConfirmationService;
use Illuminate\Http\Request;

class DiaryWeekConfirmationController extends Controller
{
    public function update(
        UpsertWeekConfirmationRequest $request,
        DiaryWeek $week,
        DiaryWeekConfirmationService $service,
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
        DiaryWeekConfirmationService $service,
    ): DiaryWeekResource {
        $this->authorize('manageWeekConfirmation', $week);

        /** @var User $actor */
        $actor = $request->user();

        return new DiaryWeekResource($service->remove($week, $actor));
    }
}
