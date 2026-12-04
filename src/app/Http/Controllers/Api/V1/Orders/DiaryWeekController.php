<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\BulkOpenSubmissionRequest;
use App\Http\Requests\Orders\CheckDiaryWeekRequest;
use App\Http\Requests\Orders\OpenSubmissionRequest;
use App\Http\Requests\Orders\ReturnDiaryWeekRequest;
use App\Http\Requests\Orders\SubmitDiaryWeekRequest;
use App\Http\Requests\Orders\UpdateDiaryWeekRequest;
use App\Http\Requests\Orders\UploadExplanationRequest;
use App\Http\Requests\Orders\UploadReportRequest;
use App\Http\Resources\BulkOpenSubmissionResource;
use App\Http\Resources\DiaryWeekResource;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Diaries\DiaryWeekService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiaryWeekController extends Controller
{
    public function uploadReport(
        UploadReportRequest $request,
        DiaryWeek $week,
        DiaryWeekService $service,
    ): DiaryWeekResource {
        $file = $request->file('file');

        abort_if($file === null, Response::HTTP_UNPROCESSABLE_ENTITY);

        /** @var User $actor */
        $actor = $request->user();

        return new DiaryWeekResource($service->uploadReport($week, $file, $actor));
    }

    public function deleteReport(
        Request $request,
        DiaryWeek $week,
        DiaryWeekService $service,
    ): DiaryWeekResource {
        $this->authorize('deleteReport', $week);

        /** @var User $actor */
        $actor = $request->user();

        return new DiaryWeekResource($service->deleteReport($week, $actor));
    }

    public function downloadReport(
        Request $request,
        DiaryWeek $week,
        AuditLogger $audit,
    ): StreamedResponse {
        abort_if($week->diary === null, Response::HTTP_NOT_FOUND);

        $this->authorize('view', $week->diary);

        $path = $this->existingPath($week->report_path);

        $audit->log($request->user(), 'week.report_downloaded', $week);

        return $this->fileResponse($path, 'report');
    }

    public function downloadExplanation(
        Request $request,
        DiaryWeek $week,
        AuditLogger $audit,
    ): StreamedResponse {
        abort_if($week->diary === null, Response::HTTP_NOT_FOUND);

        $this->authorize('view', $week->diary);

        $path = $this->existingPath($week->explanation_path);

        $audit->log($request->user(), 'week.explanation_downloaded', $week);

        return $this->fileResponse($path, 'explanation');
    }

    public function update(
        UpdateDiaryWeekRequest $request,
        DiaryWeek $week,
        DiaryWeekService $service,
    ): DiaryWeekResource {
        /** @var User $actor */
        $actor = $request->user();

        $comment = $request->validated('student_comment');
        $updated = $service->updateComment($week, $comment === null ? null : (string) $comment, $actor);

        return new DiaryWeekResource($updated);
    }

    public function submit(
        SubmitDiaryWeekRequest $request,
        DiaryWeek $week,
        DiaryWeekService $service,
    ): DiaryWeekResource {
        /** @var User $actor */
        $actor = $request->user();

        return new DiaryWeekResource($service->submit($week, $actor));
    }

    public function check(
        CheckDiaryWeekRequest $request,
        DiaryWeek $week,
        DiaryWeekService $service,
    ): DiaryWeekResource {
        /** @var User $actor */
        $actor = $request->user();

        $comment = $request->validated('reviewer_comment');

        return new DiaryWeekResource(
            $service->check($week, $comment === null ? null : (string) $comment, $actor),
        );
    }

    public function returnWeek(
        ReturnDiaryWeekRequest $request,
        DiaryWeek $week,
        DiaryWeekService $service,
    ): DiaryWeekResource {
        /** @var User $actor */
        $actor = $request->user();

        $until = CarbonImmutable::parse((string) $request->validated('until'));

        return new DiaryWeekResource($service->returnWeek(
            $week,
            (string) $request->validated('reviewer_comment'),
            $until,
            $actor,
        ));
    }

    public function uploadExplanation(
        UploadExplanationRequest $request,
        DiaryWeek $week,
        DiaryWeekService $service,
    ): DiaryWeekResource {
        $file = $request->file('file');

        abort_if($file === null, Response::HTTP_UNPROCESSABLE_ENTITY);

        /** @var User $actor */
        $actor = $request->user();

        return new DiaryWeekResource($service->uploadExplanation($week, $file, $actor));
    }

    public function deleteExplanation(
        Request $request,
        DiaryWeek $week,
        DiaryWeekService $service,
    ): DiaryWeekResource {
        $this->authorize('deleteExplanation', $week);

        /** @var User $actor */
        $actor = $request->user();

        return new DiaryWeekResource($service->deleteExplanation($week, $actor));
    }

    public function openSubmission(
        OpenSubmissionRequest $request,
        DiaryWeek $week,
        DiaryWeekService $service,
    ): DiaryWeekResource {
        /** @var User $actor */
        $actor = $request->user();

        $until = CarbonImmutable::parse((string) $request->validated('until'));

        return new DiaryWeekResource($service->openSubmission(
            $week,
            $until,
            (string) $request->validated('reason'),
            $actor,
        ));
    }

    public function openSubmissionBulk(
        BulkOpenSubmissionRequest $request,
        DiaryWeekService $service,
    ): BulkOpenSubmissionResource {
        /** @var User $actor */
        $actor = $request->user();

        /**
         * Validation guarantees a non-empty list of distinct integers.
         *
         * @var list<int> $diaryIds
         */
        $diaryIds = array_map(
            static fn (mixed $id): int => (int) $id,
            (array) $request->validated('diary_ids'),
        );

        $until = CarbonImmutable::parse((string) $request->validated('until'));

        return new BulkOpenSubmissionResource($service->openSubmissionForDiaries(
            $diaryIds,
            $until,
            (string) $request->validated('reason'),
            $actor,
        ));
    }

    public function closeSubmission(
        Request $request,
        DiaryWeek $week,
        DiaryWeekService $service,
    ): DiaryWeekResource {
        $this->authorize('closeSubmission', $week);

        /** @var User $actor */
        $actor = $request->user();

        return new DiaryWeekResource($service->closeSubmission($week, $actor));
    }

    private function existingPath(?string $path): string
    {
        abort_if($path === null, Response::HTTP_NOT_FOUND);
        abort_unless(Storage::disk('local')->exists($path), Response::HTTP_NOT_FOUND);

        return $path;
    }

    private function fileResponse(string $path, string $name): StreamedResponse
    {
        return Storage::disk('local')->download(
            $path,
            $name.'.'.pathinfo($path, PATHINFO_EXTENSION),
        );
    }
}
