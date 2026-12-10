<?php

declare(strict_types=1);

namespace App\Services\Roles;

use App\Exceptions\RoleRuleException;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Rbac\RoleCatalog;
use Illuminate\Support\Facades\DB;

/**
 * Role create/rename/delete. The matrix itself is `RoleMatrixService`; both
 * keep the controller to HTTP only.
 */
final class RoleService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Role
    {
        /** @var Role $role */
        $role = DB::transaction(function () use ($data, $actor): Role {
            // Always the web guard: during an API request the auth middleware
            // switches the default guard to sanctum, and Spatie would inherit it.
            /** @var Role $role */
            $role = Role::create([
                'name' => (string) $data['name'],
                'guard_name' => 'web',
            ]);

            $this->audit->log($actor, 'role.created', $role, [], [
                'name' => $role->name,
            ]);

            return $role;
        });

        return $role;
    }

    public function rename(Role $role, string $name, User $actor): Role
    {
        if (RoleCatalog::isSystem($role->name)) {
            throw new RoleRuleException(
                'system_role',
                __('messages.roles.system_rename_forbidden'),
                [],
                403,
            );
        }

        $before = $role->name;

        DB::transaction(function () use ($role, $name, $actor, $before): void {
            $role->update(['name' => $name]);

            $this->audit->log($actor, 'role.renamed', $role, ['name' => $before], [
                'name' => $role->name,
            ]);
        });

        return $role;
    }

    public function delete(Role $role, User $actor): void
    {
        if (RoleCatalog::isSystem($role->name)) {
            throw new RoleRuleException(
                'system_role',
                __('messages.roles.system_delete_forbidden'),
                [],
                403,
            );
        }

        DB::transaction(function () use ($role, $actor): void {
            /** @var Role $locked */
            $locked = Role::query()->whereKey($role->getKey())->lockForUpdate()->firstOrFail();

            if ($this->userCount($locked) > 0) {
                throw new RoleRuleException(
                    'role_in_use',
                    __('messages.roles.in_use'),
                    [],
                    409,
                );
            }

            $this->audit->log($actor, 'role.deleted', $locked, ['name' => $locked->name], []);
            $locked->delete();
        });
    }

    public function userCount(Role $role): int
    {
        return DB::table('model_has_roles')->where('role_id', $role->id)->count();
    }
}
