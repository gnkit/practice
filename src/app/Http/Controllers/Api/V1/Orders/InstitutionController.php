<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\StoreInstitutionRequest;
use App\Http\Requests\Orders\UpdateInstitutionRequest;
use App\Http\Resources\InstitutionResource;
use App\Models\Institution;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class InstitutionController extends Controller
{
    use ResolvesPerPage;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Institution::class);

        $query = Institution::query();

        $search = $request->string('q')->toString();
        if ($search !== '') {
            $query->whereAny(['name', 'bin', 'region'], 'like', "%{$search}%");
        }

        $institutions = $query
            ->orderBy('name')
            ->paginate($this->perPage($request));

        return InstitutionResource::collection($institutions);
    }

    public function store(StoreInstitutionRequest $request): JsonResponse
    {
        $institution = Institution::query()->create($request->validated());

        return (new InstitutionResource($institution))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Institution $institution): InstitutionResource
    {
        $this->authorize('view', $institution);

        return new InstitutionResource($institution);
    }

    public function update(UpdateInstitutionRequest $request, Institution $institution): InstitutionResource
    {
        $institution->update($request->validated());

        return new InstitutionResource($institution->refresh());
    }

    public function destroy(Institution $institution, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $institution);

        if ($institution->assignments()->exists()) {
            return response()->json([
                'message' => __('messages.reference.institution_in_use'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        $before = [
            'name' => $institution->name,
            'bin' => $institution->bin,
        ];

        DB::transaction(function () use ($institution, $audit, $before): void {
            $institution->delete();

            $audit->log(request()->user(), 'institution.deleted', $institution, $before, []);
        });

        return response()->noContent();
    }
}
