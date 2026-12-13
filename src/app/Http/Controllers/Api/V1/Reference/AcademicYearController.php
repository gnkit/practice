<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reference;

use App\Http\Controllers\Controller;
use App\Http\Resources\AcademicYearResource;
use App\Models\AcademicYear;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only academic-year list for the order header (spec 117). The data is
 * seeded; there is no admin CRUD yet.
 */
class AcademicYearController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', AcademicYear::class);

        return AcademicYearResource::collection(
            AcademicYear::query()->orderByDesc('year')->get(),
        );
    }

    public function show(AcademicYear $academicYear): AcademicYearResource
    {
        $this->authorize('view', $academicYear);

        return new AcademicYearResource($academicYear);
    }
}
