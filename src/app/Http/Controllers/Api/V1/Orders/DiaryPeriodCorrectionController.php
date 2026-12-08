<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\CorrectDiaryPeriodRequest;
use App\Http\Requests\Orders\PreviewDiaryPeriodRequest;
use App\Http\Resources\DiaryResource;
use App\Models\Diary;
use App\Models\User;
use App\Services\Diaries\DiaryPeriodCorrectionService;
use Illuminate\Http\JsonResponse;

class DiaryPeriodCorrectionController extends Controller
{
    public function preview(
        PreviewDiaryPeriodRequest $request,
        Diary $diary,
        DiaryPeriodCorrectionService $service,
    ): JsonResponse {
        /** @var list<int> $deleteIds */
        $deleteIds = array_values(array_map(
            'intval',
            (array) ($request->validated('delete_week_ids') ?? []),
        ));

        /** @var list<array{starts_on: string, ends_on: string}> $addWeeks */
        $addWeeks = $request->validated('add_weeks') ?? [];

        $weeks = $service->preview(
            $diary,
            (string) $request->validated('starts_on'),
            $request->validated('ends_on') === null
                ? null
                : (string) $request->validated('ends_on'),
            $deleteIds,
            $addWeeks,
        );

        return response()->json(['data' => ['weeks' => $weeks]]);
    }

    public function store(
        CorrectDiaryPeriodRequest $request,
        Diary $diary,
        DiaryPeriodCorrectionService $service,
    ): DiaryResource {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array{
         *     weeks: list<array{id: int|string, starts_on: string, ends_on: string}>,
         *     delete_week_ids?: list<int|string>,
         *     add_weeks?: list<array{starts_on: string, ends_on: string}>
         * } $data
         */
        $data = $request->validated();

        return new DiaryResource($service->correct($diary, $data, $actor));
    }
}
