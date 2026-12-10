<?php

declare(strict_types=1);

namespace App\Services\Roles;

use App\Exceptions\RoleRuleException;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Rbac\RoleCompatibility;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Saves the role/permission matrix. The service owns the row lock, the
 * self-lockout guard and the audit trail; the controller only validates the
 * payload and returns the message.
 */
final class RoleMatrixService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RoleCompatibility $compatibility,
    ) {}

    /**
     * @param  array<string, list<string>>  $matrix
     */
    public function save(array $matrix, User $actor): void
    {
        $this->assertAdminRoleIsUnchanged($matrix);

        $this->assertActorRetainsRoleManager($matrix, $actor);
        $this->assertRolesExist($matrix);
        $this->assertCompatibility($matrix, $actor);

        // Resolve permissions to models up front: Spatie's syncPermissions()
        // looks names up using the *default guard*, which is "sanctum" while
        // an API request is being handled.
        $catalog = Permission::query()
            ->where('guard_name', 'web')
            ->get()
            ->keyBy('name');

        try {
            DB::transaction(function () use ($matrix, $actor, $catalog): void {
                // Serialise matrix edits: the final "someone can manage roles"
                // check must see the other transaction's committed state.
                Role::query()->lockForUpdate()->get();

                foreach ($matrix as $roleName => $permissions) {
                    /** @var Role $role */
                    $role = Role::findByName($roleName, 'web');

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
                    $this->audit->log($actor, 'role.permissions_updated', $role, [
                        'permissions' => $before,
                    ], [
                        'permissions' => $after,
                    ]);
                }

                app(PermissionRegistrar::class)->forgetCachedPermissions();

                if (! $this->someoneCanManageRoles()) {
                    throw new RoleRuleException(
                        'no_role_manager',
                        __('messages.roles.no_manager'),
                    );
                }
            });
        } catch (RoleRuleException $exception) {
            app(PermissionRegistrar::class)->forgetCachedPermissions();

            throw $exception;
        } finally {
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    /**
     * @param  array<string, list<string>>  $matrix
     */
    private function assertAdminRoleIsUnchanged(array &$matrix): void
    {
        if (! array_key_exists('admin', $matrix)) {
            return;
        }

        // The administrator role is fixed: it always keeps the wildcard set.
        // Otherwise an admin could strip roles.view/users.manage from itself
        // and lose the UI path back to the matrix.
        /** @var Role $admin */
        $admin = Role::findByName('admin', 'web');
        $current = $admin->permissions()->pluck('name')->sort()->values()->all();
        $incoming = array_values(array_unique($matrix['admin']));
        sort($incoming);

        if ($current !== $incoming) {
            throw new RoleRuleException(
                'admin_role_immutable',
                __('messages.roles.admin_immutable'),
            );
        }

        unset($matrix['admin']);
    }

    /**
     * @param  array<string, list<string>>  $matrix
     */
    private function assertActorRetainsRoleManager(array $matrix, User $actor): void
    {
        foreach ($actor->getRoleNames()->all() as $actorRole) {
            $permissions = array_key_exists($actorRole, $matrix)
                ? $matrix[$actorRole]
                : Role::findByName($actorRole, 'web')->permissions()->pluck('name')->all();

            if (in_array('roles.manage', $permissions, true)) {
                return;
            }
        }

        throw new RoleRuleException('self_lockout', __('messages.roles.self_lockout'));
    }

    /**
     * @param  array<string, list<string>>  $matrix
     */
    private function assertRolesExist(array $matrix): void
    {
        foreach (array_keys($matrix) as $roleName) {
            if (! Role::query()->where('name', $roleName)->exists()) {
                throw new RoleRuleException(
                    'unknown_role',
                    __('messages.roles.unknown', ['name' => $roleName]),
                );
            }
        }
    }

    /**
     * @param  array<string, list<string>>  $matrix
     */
    private function assertCompatibility(array $matrix, User $actor): void
    {
        foreach ($matrix as $roleName => $permissions) {
            try {
                $this->compatibility->assertAllowed($roleName, $permissions);
            } catch (RoleRuleException $exception) {
                $role = Role::query()->where('name', $exception->context['role'] ?? '')->first();

                if ($role !== null) {
                    $this->audit->log(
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

                throw $exception;
            }
        }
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
}
