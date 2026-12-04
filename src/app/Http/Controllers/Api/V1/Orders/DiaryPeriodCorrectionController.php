<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\CorrectDiaryPeriodRequest;
use App\Http\Resources\DiaryResource;
use App\Models\Diary;
use App\Models\User;
use App\Services\Diaries\DiaryPeriodCorrectionService;

class DiaryPeriodCorrectionController extends Controller
{
    public function store(
        CorrectDiaryPeriodRequest $request,
        Diary $diary,
        DiaryPeriodCorrectionService $service,
    ): DiaryResource {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array{
         *     weeks: list<array{id: int|string, starts_on: string, ends_on: string}>,
         *     reason: string,
         *     confirm: bool
         * } $data
         */
        $data = $request->validated();

        return new DiaryResource($service->correct($diary, $data, $actor));
    }
}
