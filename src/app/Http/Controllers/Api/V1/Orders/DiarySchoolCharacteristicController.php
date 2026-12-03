<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\UpdateSchoolCharacteristicRequest;
use App\Http\Requests\Orders\UploadSchoolCharacteristicRequest;
use App\Http\Resources\DiaryResource;
use App\Models\Diary;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Diaries\DiarySchoolCharacteristicService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DiarySchoolCharacteristicController extends Controller
{
    /** @var list<string> */
    private const RELATIONS = [
        'assignment.order',
        'assignment.student',
        'assignment.institution',
        'weeks.schoolConfirmations.user',
        'reviewers.user',
    ];

    public function update(
        UpdateSchoolCharacteristicRequest $request,
        Diary $diary,
        DiarySchoolCharacteristicService $service,
    ): DiaryResource {
        /** @var User $actor */
        $actor = $request->user();

        $text = $request->validated('school_characteristic');

        return $this->resource(
            $service->updateText($diary, $text === null ? null : (string) $text, $actor),
        );
    }

    public function upload(
        UploadSchoolCharacteristicRequest $request,
        Diary $diary,
        DiarySchoolCharacteristicService $service,
    ): DiaryResource {
        $file = $request->file('file');

        abort_if($file === null, Response::HTTP_UNPROCESSABLE_ENTITY);

        /** @var User $actor */
        $actor = $request->user();

        return $this->resource($service->upload($diary, $file, $actor));
    }

    public function download(
        Request $request,
        Diary $diary,
        AuditLogger $audit,
    ): StreamedResponse {
        $this->authorize('view', $diary);

        $path = $diary->school_characteristic_path;

        abort_if($path === null, Response::HTTP_NOT_FOUND);
        abort_unless(Storage::disk('local')->exists($path), Response::HTTP_NOT_FOUND);

        $audit->log($request->user(), 'diary.school_characteristic_downloaded', $diary);

        return Storage::disk('local')->download(
            $path,
            'characteristic.'.pathinfo($path, PATHINFO_EXTENSION),
        );
    }

    public function deleteFile(
        Request $request,
        Diary $diary,
        DiarySchoolCharacteristicService $service,
    ): DiaryResource {
        $this->authorize('manageSchoolCharacteristic', $diary);

        /** @var User $actor */
        $actor = $request->user();

        return $this->resource($service->deleteFile($diary, $actor));
    }

    private function resource(Diary $diary): DiaryResource
    {
        return new DiaryResource($diary->load(self::RELATIONS));
    }
}
