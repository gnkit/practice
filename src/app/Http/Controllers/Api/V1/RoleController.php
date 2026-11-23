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
use App\Services\AuditLogger;
use App\Support\Rbac\RoleCatalog;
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

    public function permissions(Request $request): JsonResponse
    {
        $canView = $request->user()?->can('roles.view') ?? false;
        abort_unless($canView, Response::HTTP_FORBIDDEN);

        /** @var array<string, array{label: string, permissions: array<string, string>}> $groups */
        $groups = config('permissions.groups', []);
        $data = [];

        foreach ($groups as $key => $group) {
            $permissions = [];

            foreach ($group['permissions'] as $name => $label) {
                $permissions[] = ['name' => $name, 'label' => $label];
            }

            $data[] = [
                'key' => (string) $key,
                'label' => $group['label'],
                'permissions' => $permissions,
            ];
        }

        return response()->json(['data' => $data]);
    }

    public function store(StoreRoleRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();

        /** @var Role $role */
        // Always the web guard: during an API request the auth middleware
        // switches the default guard to sanctum, and Spatie would inherit it.
        $role = Role::create([
            'name' => (string) $data['name'],
            'guard_name' => 'web',
        ]);

        $audit->log($request->user(), 'role.created', $role, [], [
            'name' => $role->name,
        ]);

        $role->setAttribute('users_count', 0);

        return (new RoleResource($role->load('permissions')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(UpdateRoleRequest $request, Role $role, AuditLogger $audit): RoleResource|JsonResponse
    {
        if (RoleCatalog::isSystem($role->name)) {
            return response()->json([
                'message' => 'Системную роль переименовать нельзя: её имя используется в коде.',
                'code' => 'system_role',
            ], Response::HTTP_FORBIDDEN);
        }

        $before = $role->name;
        $role->update(['name' => (string) $request->validated()['name']]);

        $audit->log($request->user(), 'role.renamed', $role, ['name' => $before], [
            'name' => $role->name,
        ]);

        $role->setAttribute('users_count', $this->userCount($role));

        return new RoleResource($role->load('permissions'));
    }

    public function destroy(Request $request, Role $role, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $role);

        if (RoleCatalog::isSystem($role->name)) {
            return response()->json([
                'message' => 'Системную роль удалить нельзя.',
                'code' => 'system_role',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($this->userCount($role) > 0) {
            return response()->json([
                'message' => 'У роли есть пользователи. Сначала назначьте им другую роль.',
                'code' => 'role_in_use',
            ], Response::HTTP_CONFLICT);
        }

        $audit->log($request->user(), 'role.deleted', $role, ['name' => $role->name], []);
        $role->delete();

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
    ): JsonResponse {
        /** @var array<string, list<string>> $matrix */
        $matrix = $request->validated()['matrix'];
        /** @var User $actor */
        $actor = $request->user();

        $actorRoles = $actor->getRoleNames()->all();

        foreach ($actorRoles as $actorRole) {
            if (! array_key_exists($actorRole, $matrix)) {
                continue;
            }

            if (! in_array('roles.manage', $matrix[$actorRole], true)) {
                return response()->json([
                    'message' => 'Нельзя лишить себя права управлять ролями.',
                    'code' => 'self_lockout',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        foreach (array_keys($matrix) as $roleName) {
            if (! Role::query()->where('name', $roleName)->exists()) {
                return response()->json([
                    'message' => 'Роль не найдена: '.$roleName,
                    'code' => 'unknown_role',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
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
                    'message' => 'В системе не останется ни одного пользователя с правом управлять ролями.',
                    'code' => 'no_role_manager',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }

            throw $exception;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json(['message' => 'Матрица прав сохранена.']);
    }
}
