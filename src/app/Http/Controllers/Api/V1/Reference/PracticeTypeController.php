<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reference;

use App\Http\Controllers\Controller;
use App\Http\Resources\PracticeTypeResource;
use App\Models\PracticeType;
use App\Support\SearchTerm;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only practice-type list for the order header (spec 117).
 */
class PracticeTypeController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', PracticeType::class);

        $query = PracticeType::query();

        $pattern = SearchTerm::pattern($request->string('q')->toString());
        if ($pattern !== null) {
            $query->whereAny(['code', 'name_ru', 'name_kk', 'name_en'], 'like', $pattern);
        }

        return PracticeTypeResource::collection($query->orderBy('name_ru')->get());
    }

    public function show(PracticeType $practiceType): PracticeTypeResource
    {
        $this->authorize('view', $practiceType);

        return new PracticeTypeResource($practiceType);
    }
}
