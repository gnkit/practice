<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reference;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reference\ReferenceIndexRequest;
use App\Http\Requests\Reference\StoreFacultyRequest;
use App\Http\Requests\Reference\UpdateFacultyRequest;
use App\Http\Resources\FacultyResource;
use App\Models\Faculty;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class FacultyController extends Controller
{
    public function index(ReferenceIndexRequest $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Faculty::class);

        $query = Faculty::query();

        $search = $request->string('q')->toString();
        if ($search !== '') {
            $query->whereAny(['name_ru', 'name_kk', 'name_en'], 'like', "%{$search}%");
        }

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');
        $column = in_array($column, ['name_ru', 'created_at'], true) ? $column : 'name_ru';
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';

        $faculties = $query
            ->orderBy($column, $direction)
            ->paginate($request->integer('per_page') ?: 20);

        return FacultyResource::collection($faculties);
    }

    public function store(StoreFacultyRequest $request): JsonResponse
    {
        $faculty = Faculty::query()->create($request->validated());

        return (new FacultyResource($faculty))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Faculty $faculty): FacultyResource
    {
        $this->authorize('view', $faculty);

        return new FacultyResource($faculty);
    }

    public function update(UpdateFacultyRequest $request, Faculty $faculty): FacultyResource
    {
        $faculty->update($request->validated());

        return new FacultyResource($faculty->refresh());
    }

    public function destroy(Faculty $faculty, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $faculty);

        if ($faculty->departments()->exists()) {
            return response()->json([
                'message' => __('messages.reference.faculty_in_use'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        if (User::query()->where('faculty_id', $faculty->id)->exists()) {
            return response()->json([
                'message' => __('messages.reference.faculty_has_users'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        $before = [
            'name_ru' => $faculty->name_ru,
            'name_kk' => $faculty->name_kk,
            'name_en' => $faculty->name_en,
        ];

        DB::transaction(function () use ($faculty, $audit, $before): void {
            $faculty->delete();

            $audit->log(request()->user(), 'faculty.deleted', $faculty, $before, []);
        });

        return response()->noContent();
    }
}
