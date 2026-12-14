<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reference;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reference\ReferenceIndexRequest;
use App\Http\Requests\Reference\StorePracticeTypeRequest;
use App\Http\Requests\Reference\UpdatePracticeTypeRequest;
use App\Http\Resources\PracticeTypeResource;
use App\Models\Order;
use App\Models\PracticeType;
use App\Services\AuditLogger;
use App\Support\ReferenceDeletion;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class PracticeTypeController extends Controller
{
    public function index(ReferenceIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', PracticeType::class);

        $query = PracticeType::query();

        $pattern = SearchTerm::pattern($request->string('q')->toString());
        if ($pattern !== null) {
            $query->whereAny(['code', 'name_ru', 'name_kk', 'name_en'], 'like', $pattern);
        }

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');
        if (in_array($column, ['code', 'name_ru', 'created_at'], true)) {
            $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');
        } else {
            $query->orderBy('name_ru');
        }

        return PracticeTypeResource::collection(
            $query->paginate($request->integer('per_page') ?: 20),
        );
    }

    public function store(StorePracticeTypeRequest $request): JsonResponse
    {
        $type = PracticeType::query()->create($request->validated());

        return (new PracticeTypeResource($type))->response()->setStatusCode(Response::HTTP_CREATED);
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

    public function destroy(PracticeType $practiceType, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $practiceType);

        $before = [
            'code' => $practiceType->code,
            'name_ru' => $practiceType->name_ru,
            'name_kk' => $practiceType->name_kk,
            'name_en' => $practiceType->name_en,
        ];

        $deleted = ReferenceDeletion::run(
            $practiceType,
            request()->user(),
            $audit,
            'practice_type.deleted',
            $before,
            static fn (Model $locked): bool => ! Order::query()
                ->where('practice_type_id', $locked->getKey())
                ->exists(),
        );

        if (! $deleted) {
            return response()->json([
                'message' => __('messages.reference.practice_type_in_use'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        return response()->noContent();
    }
}
