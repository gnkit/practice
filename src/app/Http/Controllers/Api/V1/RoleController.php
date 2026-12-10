<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\RoleRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Roles\StoreRoleRequest;
use App\Http\Requests\Roles\UpdateMatrixRequest;
use App\Http\Requests\Roles\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Rbac\PermissionCatalog;
use App\Support\Rbac\RoleCatalog;
use App\Support\Rbac\RoleCompatibility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Role::class);

        $roles = Role::query()
            ->with('permissions')
            ->orderBy('name')
            ->get();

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

    public function store(StoreRoleRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();

        /** @var Role $role */
        $role = DB::transaction(function () use ($data, $request, $audit): Role {
            // Always the web guard: during an API request the auth middleware
            // switches the default guard to sanctum, and Spatie would inherit it.
            /** @var Role $role */
            $role = Role::create([
                'name' => (string) $data['name'],
                'guard_name' => 'web',
            ]);

            $audit->log($request->user(), 'role.created', $role, [], [
                'name' => $role->name,
            ]);

            return $role;
        });

        $role->setAttribute('users_count', 0);

        return (new RoleResource($role->load('permissions')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateRoleRequest $request, Role $role, AuditLogger $audit): RoleResource|JsonResponse
    {
        if (RoleCatalog::isSystem($role->name)) {
            return response()->json([
                'message' => __('messages.roles.system_rename_forbidden'),
                'code' => 'system_role',
            ], Response::HTTP_FORBIDDEN);
        }

        $before = $role->name;

        DB::transaction(function () use ($role, $request, $audit, $before): void {
            $role->update(['name' => (string) $request->validated()['name']]);

            $audit->log($request->user(), 'role.renamed', $role, ['name' => $before], [
                'name' => $role->name,
            ]);
        });

        $role->setAttribute('users_count', $this->userCount($role));

        return new RoleResource($role->load('permissions'));
    }

    public function destroy(Request $request, Role $role, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $role);

        if (RoleCatalog::isSystem($role->name)) {
            return response()->json([
                'message' => __('messages.roles.system_delete_forbidden'),
                'code' => 'system_role',
            ], Response::HTTP_FORBIDDEN);
        }

        $inUse = DB::transaction(function () use ($request, $role, $audit): bool {
            /** @var Role $locked */
            $locked = Role::query()->whereKey($role->getKey())->lockForUpdate()->firstOrFail();

            if ($this->userCount($locked) > 0) {
                return true;
            }

            $audit->log($request->user(), 'role.deleted', $locked, ['name' => $locked->name], []);
            $locked->delete();

            return false;
        });

        if ($inUse) {
            return response()->json([
                'message' => __('messages.roles.in_use'),
                'code' => 'role_in_use',
            ], Response::HTTP_CONFLICT);
        }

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

    private function userCount(Role $role): int
    {
        return DB::table('model_has_roles')->where('role_id', $role->id)->count();
    }

    private function someoneCanManageRoles(): bool
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('role_has_permissions', 'roles.id', '=', 'role_has_permissions.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->where('permissions.name', 'roles.manage')
            ->where('model_has_roles.model_type', User::class)
            ->exists();
    }

    public function updateMatrix(
        UpdateMatrixRequest $request,
        AuditLogger $audit,
        RoleCompatibility $compatibility,
    ): JsonResponse {
        /** @var array<string, list<string>> $matrix */
        $matrix = $request->validated()['matrix'];
        /** @var User $actor */
        $actor = $request->user();

        // The administrator role is fixed: it always keeps the wildcard set.
        // Otherwise an admin could strip roles.view/users.manage from itself
        // and lose the UI path back to the matrix.
        if (array_key_exists('admin', $matrix)) {
            $admin = Role::findByName('admin', 'web');
            $current = $admin->permissions()->pluck('name')->sort()->values()->all();
            $incoming = array_values(array_unique($matrix['admin']));
            sort($incoming);

            if ($current !== $incoming) {
                return response()->json([
                    'message' => __('messages.roles.admin_immutable'),
                    'code' => 'admin_role_immutable',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            unset($matrix['admin']);
        }

        $actorRoles = $actor->getRoleNames()->all();
        $retainsRoleManager = false;

        foreach ($actorRoles as $actorRole) {
            $permissions = array_key_exists($actorRole, $matrix)
                ? $matrix[$actorRole]
                : Role::findByName($actorRole, 'web')->permissions()->pluck('name')->all();

            if (in_array('roles.manage', $permissions, true)) {
                $retainsRoleManager = true;

                break;
            }
        }

        if (! $retainsRoleManager) {
            return response()->json([
                'message' => __('messages.roles.self_lockout'),
                'code' => 'self_lockout',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        foreach (array_keys($matrix) as $roleName) {
            if (! Role::query()->where('name', $roleName)->exists()) {
                return response()->json([
                    'message' => __('messages.roles.unknown', ['name' => $roleName]),
                    'code' => 'unknown_role',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        try {
            foreach ($matrix as $roleName => $permissions) {
                $compatibility->assertAllowed($roleName, $permissions);
            }
        } catch (RoleRuleException $exception) {
            $role = Role::query()->where('name', $exception->context['role'] ?? '')->first();

            if ($role !== null) {
                $audit->log(
                    $actor,
                    'role.matrix_rejected',
                    $role,
                    ['permissions' => $role->permissions()->pluck('name')->sort()->values()->all()],
                    [
                        'permissions' => $matrix[$role->name] ?? [],
                        'code' => $exception->errorCode,
                    ],
                );
            }

            return $exception->render($request);
        }

        // Resolve permissions to models up front: Spatie's syncPermissions()
        // looks names up using the *default guard*, which is "sanctum" while
        // an API request is being handled.
        $catalog = Permission::query()
            ->where('guard_name', 'web')
            ->get()
            ->keyBy('name');

        try {
            DB::transaction(function () use ($matrix, $actor, $audit, $catalog): void {
                // Serialise matrix edits: the final "someone can manage roles"
                // check must see the other transaction's committed state.
                Role::query()->lockForUpdate()->get();

                foreach ($matrix as $roleName => $permissions) {
                    $role = Role::findByName($roleName, 'web');

                    if (! $role instanceof Role) {
                        throw new RuntimeException('unknown_role');
                    }

                    $before = $role->permissions()->pluck('name')->sort()->values()->all();
                    $after = array_values(array_unique($permissions));
                    sort($after);

                    if ($before === $after) {
                        continue;
                    }

                    $models = [];

                    foreach ($after as $name) {
                        $permission = $catalog->get($name);

                        if ($permission !== null) {
                            $models[] = $permission;
                        }
                    }

                    $role->syncPermissions($models);
                    $audit->log($actor, 'role.permissions_updated', $role, [
                        'permissions' => $before,
                    ], [
                        'permissions' => $after,
                    ]);
                }

                app(PermissionRegistrar::class)->forgetCachedPermissions();

                if (! $this->someoneCanManageRoles()) {
                    throw new RuntimeException('no_role_manager');
                }
            });
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'no_role_manager') {
                app(PermissionRegistrar::class)->forgetCachedPermissions();

                return response()->json([
                    'message' => __('messages.roles.no_manager'),
                    'code' => 'no_role_manager',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            throw $exception;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json(['message' => __('messages.roles.matrix_saved')]);
    }
}
