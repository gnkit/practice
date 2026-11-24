<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Enums\AttachmentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\SubmitDiaryWeekRequest;
use App\Http\Requests\Orders\UpdateDiaryWeekRequest;
use App\Http\Requests\Orders\UploadAttachmentRequest;
use App\Http\Resources\AttachmentResource;
use App\Http\Resources\DiaryWeekResource;
use App\Models\Attachment;
use App\Models\DiaryWeek;
use App\Models\User;
use App\Services\Diaries\DiaryWeekService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiaryWeekController extends Controller
{
    public function storeAttachment(
        UploadAttachmentRequest $request,
        DiaryWeek $week,
        DiaryWeekService $service,
    ): JsonResponse {
        $file = $request->file('file');

        abort_if($file === null, Response::HTTP_UNPROCESSABLE_ENTITY);

        /** @var User $actor */
        $actor = $request->user();

        $attachment = $service->attach(
            $week,
            $file,
            AttachmentType::from((string) $request->validated('type')),
            $actor,
        );

        return (new AttachmentResource($attachment))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function destroyAttachment(
        Request $request,
        DiaryWeek $week,
        Attachment $attachment,
        DiaryWeekService $service,
    ): Response {
        abort_unless($attachment->diary_week_id === $week->id, Response::HTTP_NOT_FOUND);

        $this->authorize('upload', $week);

        /** @var User $actor */
        $actor = $request->user();

        $service->deleteAttachment($attachment, $actor);

        return response()->noContent();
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

    public function download(Attachment $attachment): StreamedResponse
    {
        $this->authorize('download', $attachment);

        $disk = Storage::disk('local');

        abort_unless($disk->exists($attachment->path), Response::HTTP_NOT_FOUND);

        return $disk->download($attachment->path, $attachment->original_name);
    }
}
