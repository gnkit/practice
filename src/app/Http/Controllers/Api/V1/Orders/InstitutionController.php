<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\StoreInstitutionRequest;
use App\Http\Requests\Orders\UpdateInstitutionRequest;
use App\Http\Resources\InstitutionResource;
use App\Models\Institution;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Reference\InstitutionService;
use App\Support\SearchTerm;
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
        $pattern = SearchTerm::pattern($search);
        if ($pattern !== null) {
            $query->whereAny(['name', 'bin', 'region'], 'like', $pattern);
        }

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');

        if (in_array($column, ['name', 'created_at'], true)) {
            $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc');
        } else {
            $query->orderBy('name');
        }

        $institutions = $query
            ->withCount(['assignments', 'users'])
            ->paginate($this->perPage($request));

        return InstitutionResource::collection($institutions);
    }

    public function store(StoreInstitutionRequest $request, AuditLogger $audit): JsonResponse
    {
        $institution = DB::transaction(function () use ($request, $audit): Institution {
            $institution = Institution::query()->create($request->validated());

            $audit->log($request->user(), 'institution.created', $institution, [], [
                'name' => $institution->name,
                'bin' => $institution->bin,
            ]);

            return $institution;
        });

        $institution->setAttribute('assignments_count', 0);
        $institution->setAttribute('users_count', 0);

        return (new InstitutionResource($institution))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Institution $institution): InstitutionResource
    {
        $this->authorize('view', $institution);

        return new InstitutionResource($institution->loadCount(['assignments', 'users']));
    }

    public function update(
        UpdateInstitutionRequest $request,
        Institution $institution,
        AuditLogger $audit,
    ): InstitutionResource {
        $before = [
            'name' => $institution->name,
            'bin' => $institution->bin,
            'region' => $institution->region,
            'address' => $institution->address,
        ];

        DB::transaction(function () use ($request, $institution, $audit, $before): void {
            $institution->update($request->validated());

            $audit->log($request->user(), 'institution.updated', $institution, $before, [
                'name' => $institution->name,
                'bin' => $institution->bin,
                'region' => $institution->region,
                'address' => $institution->address,
            ]);
        });

        return new InstitutionResource($institution->refresh()->loadCount(['assignments', 'users']));
    }

    public function destroy(
        Request $request,
        Institution $institution,
        InstitutionService $service,
    ): Response {
        $this->authorize('delete', $institution);

        /** @var User $user */
        $user = $request->user();

        $service->delete($institution, $user);

        return response()->noContent();
    }
}
