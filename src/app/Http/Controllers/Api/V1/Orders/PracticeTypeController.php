<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\StorePracticeTypeRequest;
use App\Http\Requests\Orders\UpdatePracticeTypeRequest;
use App\Http\Resources\PracticeTypeResource;
use App\Models\PracticeType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PracticeTypeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', PracticeType::class);

        $query = PracticeType::query();

        $search = $request->string('q')->toString();
        if ($search !== '') {
            $query->whereAny(['name_ru', 'name_kz', 'name_en'], 'like', "%{$search}%");
        }

        $types = $query
            ->orderBy('name_ru')
            ->paginate($request->integer('per_page') ?: 20);

        return PracticeTypeResource::collection($types);
    }

    public function store(StorePracticeTypeRequest $request): JsonResponse
    {
        $type = PracticeType::query()->create($request->validated());

        return (new PracticeTypeResource($type))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(PracticeType $practiceType): PracticeTypeResource
    {
        $this->authorize('view', $practiceType);

        return new PracticeTypeResource($practiceType);
    }

    public function update(UpdatePracticeTypeRequest $request, PracticeType $practiceType): PracticeTypeResource
    {
        $practiceType->update($request->validated());

        return new PracticeTypeResource($practiceType->refresh());
    }

    public function destroy(PracticeType $practiceType): Response
    {
        $this->authorize('delete', $practiceType);

        // Referenced by diaries once slice 050 lands; for now a plain delete.
        $practiceType->delete();

        return response()->noContent();
    }
}
