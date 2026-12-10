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
            ->withCount(['assignments', 'users'])
            ->orderBy('name')
            ->paginate($this->perPage($request));

        return InstitutionResource::collection($institutions);
    }

    public function store(StoreInstitutionRequest $request, AuditLogger $audit): JsonResponse
    {
        $institution = Institution::query()->create($request->validated());
        $institution->setAttribute('assignments_count', 0);
        $institution->setAttribute('users_count', 0);

        $audit->log($request->user(), 'institution.created', $institution, [], [
            'name' => $institution->name,
            'bin' => $institution->bin,
        ]);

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

        $institution->update($request->validated());

        $audit->log($request->user(), 'institution.updated', $institution, $before, [
            'name' => $institution->name,
            'bin' => $institution->bin,
            'region' => $institution->region,
            'address' => $institution->address,
        ]);

        return new InstitutionResource($institution->refresh()->loadCount(['assignments', 'users']));
    }

    public function destroy(Institution $institution, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $institution);

        $conflict = DB::transaction(function () use ($institution, $audit): ?string {
            /** @var Institution $locked */
            $locked = Institution::query()->whereKey($institution->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->assignments()->exists()) {
                return 'in_use';
            }

            if (User::query()->where('institution_id', $locked->id)->exists()) {
                return 'has_users';
            }

            $before = [
                'name' => $locked->name,
                'bin' => $locked->bin,
            ];

            $locked->delete();
            $audit->log(request()->user(), 'institution.deleted', $locked, $before, []);

            return null;
        });

        if ($conflict !== null) {
            return response()->json([
                'message' => $conflict === 'in_use'
                    ? __('messages.reference.institution_in_use')
                    : __('messages.reference.institution_has_users'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        return response()->noContent();
    }
}
