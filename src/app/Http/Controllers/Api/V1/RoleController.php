<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Roles\StoreRoleRequest;
use App\Http\Requests\Roles\UpdateMatrixRequest;
use App\Http\Requests\Roles\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use App\Models\User;
use App\Services\Roles\RoleMatrixService;
use App\Services\Roles\RoleService;
use App\Support\Rbac\PermissionCatalog;
use App\Support\Rbac\RoleCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RoleController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Role::class);

        $roles = Role::query()
            ->with('permissions')
            ->orderBy('name')
            ->get();

        $priority = array_flip(array_keys(RoleCatalog::roles()));

        $roles = $roles
            ->sort(static function (Role $left, Role $right) use ($priority): int {
                $leftRank = $priority[$left->name] ?? PHP_INT_MAX;
                $rightRank = $priority[$right->name] ?? PHP_INT_MAX;

                return [$leftRank, $left->name] <=> [$rightRank, $right->name];
            })
            ->values();

        $counts = $this->userCounts();

        foreach ($roles as $role) {
            $role->setAttribute('users_count', (int) ($counts[$role->id] ?? 0));
        }

        return RoleResource::collection($roles);
    }

    /**
     * Lightweight role catalog for user forms and filters. It intentionally
     * exposes no permissions, so users with `users.view` can label and filter
     * users without being able to read the RBAC matrix.
     */
    public function options(Request $request): JsonResponse
    {
        $canView = $request->user() !== null
            && ($request->user()->can('users.view') || $request->user()->can('roles.view'));

        abort_unless($canView, Response::HTTP_FORBIDDEN);

        $roles = Role::query()
            ->orderBy('name')
            ->get(['name'])
            ->map(static fn (Role $role): array => [
                'name' => $role->name,
                'label' => RoleCatalog::label($role->name),
                'family' => RoleCatalog::family($role->name),
                'combinable' => RoleCatalog::combinable($role->name),
            ]);

        return response()->json(['data' => $roles]);
    }

    public function permissions(Request $request): JsonResponse
    {
        $canView = $request->user()?->can('roles.view') ?? false;
        abort_unless($canView, Response::HTTP_FORBIDDEN);

        $data = [];

        foreach (PermissionCatalog::groups() as $key => $group) {
            $permissions = [];

            foreach (array_keys($group['permissions']) as $name) {
                $permissions[] = [
                    'name' => $name,
                    'label' => PermissionCatalog::permissionLabel($name),
                ];
            }

            $data[] = [
                'key' => (string) $key,
                'label' => PermissionCatalog::groupLabel((string) $key),
                'permissions' => $permissions,
            ];
        }

        return response()->json(['data' => $data]);
    }

    public function store(StoreRoleRequest $request, RoleService $service): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $role = $service->create($request->validated(), $actor);
        $role->setAttribute('users_count', 0);

        return (new RoleResource($role->load('permissions')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(
        UpdateRoleRequest $request,
        Role $role,
        RoleService $service,
    ): RoleResource {
        /** @var User $actor */
        $actor = $request->user();

        $role = $service->rename($role, (string) $request->validated()['name'], $actor);
        $role->setAttribute('users_count', $service->userCount($role));

        return new RoleResource($role->load('permissions'));
    }

    public function destroy(Request $request, Role $role, RoleService $service): Response
    {
        $this->authorize('delete', $role);

        /** @var User $actor */
        $actor = $request->user();

        $service->delete($role, $actor);

        return response()->noContent();
    }

    /**
     * Spatie's Role::users() resolves the related model from the guard stored
     * on the instance and falls back to the current default guard, which is
     * "sanctum" during an API request. Reading the pivot directly is stable.
     *
     * @return Collection<int, int>
     */
    private function userCounts(): Collection
    {
        return DB::table('model_has_roles')
            ->selectRaw('role_id, count(*) as aggregate')
            ->groupBy('role_id')
            ->pluck('aggregate', 'role_id')
            ->map(static fn (mixed $value): int => (int) $value);
    }

    public function updateMatrix(
        UpdateMatrixRequest $request,
        RoleMatrixService $service,
    ): JsonResponse {
        /** @var array<string, list<string>> $matrix */
        $matrix = $request->validated()['matrix'];
        /** @var User $actor */
        $actor = $request->user();

        $service->save($matrix, $actor);

        return response()->json(['message' => __('messages.roles.matrix_saved')]);
    }
}
