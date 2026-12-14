<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reference;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reference\ReferenceIndexRequest;
use App\Http\Requests\Reference\StoreAcademicYearRequest;
use App\Http\Requests\Reference\UpdateAcademicYearRequest;
use App\Http\Resources\AcademicYearResource;
use App\Models\AcademicYear;
use App\Models\Order;
use App\Services\AuditLogger;
use App\Support\ReferenceDeletion;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AcademicYearController extends Controller
{
    public function index(ReferenceIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', AcademicYear::class);

        $query = AcademicYear::query();

        $pattern = SearchTerm::pattern($request->string('q')->toString());
        if ($pattern !== null) {
            $query->where('year', 'like', $pattern);
        }

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');
        if (in_array($column, ['year', 'starts_on', 'created_at'], true)) {
            $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');
        } else {
            $query->orderByDesc('year');
        }

        return AcademicYearResource::collection(
            $query->paginate($request->integer('per_page') ?: 20),
        );
    }

    public function store(StoreAcademicYearRequest $request): JsonResponse
    {
        $year = AcademicYear::query()->create($request->validated());

        return (new AcademicYearResource($year))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(AcademicYear $academicYear): AcademicYearResource
    {
        $this->authorize('view', $academicYear);

        return new AcademicYearResource($academicYear);
    }

    public function update(UpdateAcademicYearRequest $request, AcademicYear $academicYear): AcademicYearResource
    {
        $academicYear->update($request->validated());

        return new AcademicYearResource($academicYear->refresh());
    }

    public function destroy(AcademicYear $academicYear, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $academicYear);

        $before = [
            'year' => $academicYear->year,
            'starts_on' => $academicYear->starts_on?->toDateString(),
            'ends_on' => $academicYear->ends_on?->toDateString(),
        ];

        $deleted = ReferenceDeletion::run(
            $academicYear,
            request()->user(),
            $audit,
            'academic_year.deleted',
            $before,
            static fn (Model $locked): bool => ! Order::query()
                ->where('academic_year', $locked->getAttribute('year'))
                ->exists(),
        );

        if (! $deleted) {
            return response()->json([
                'message' => __('messages.reference.academic_year_in_use'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        return response()->noContent();
    }
}
