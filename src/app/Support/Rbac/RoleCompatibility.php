<?php

declare(strict_types=1);

namespace App\Support\Rbac;

use App\Exceptions\RoleRuleException;

/**
 * Server-side guard for the admin-editable permission matrix and for role
 * assignment. It keeps dangerous combinations out even if the SPA is bypassed.
 */
final class RoleCompatibility
{
    /** @var list<string> */
    private const ISOLATED_ALLOWED = ['diaries.view'];

    /** @var list<string> */
    public const ADMIN_ONLY_WRITE = [
        'reference.manage',
        'users.manage',
        'users.import',
        'orders.manage',
        'assignments.manage',
        'diaries.manage',
        'diaries.manage_past_submission',
        'diaries.regrade',
        'roles.manage',
    ];

    /** @var list<string> */
    public const ADMIN_ONLY_READ = ['roles.view'];

    /**
     * @param  list<string>  $permissions
     */
    public function assertAllowed(string $role, array $permissions): void
    {
        $family = RoleCatalog::family($role);
        $permissions = array_values(array_unique($permissions));

        if ($family === 'student' || $family === 'external') {
            $this->assertSubset($role, $permissions, self::ISOLATED_ALLOWED);
        }

        if ($role !== 'admin') {
            $forbidden = array_values(array_intersect(
                $permissions,
                [...self::ADMIN_ONLY_WRITE, ...self::ADMIN_ONLY_READ],
            ));

            if ($forbidden !== []) {
                throw $this->forbidden($role, $forbidden[0]);
            }
        }
    }

    /**
     * Validates a role set before assignment: one family, the right cardinality
     * and no mixing of student, external and staff roles.
     *
     * @param  list<string>  $roles
     */
    public function assertRoleSet(array $roles): void
    {
        $roles = array_values(array_unique($roles));

        if ($roles === []) {
            throw new RoleRuleException(
                'role_last_required',
                __('messages.roles.role_last_required'),
            );
        }

        $families = array_values(array_unique(array_map(
            static fn (string $role): string => RoleCatalog::family($role),
            $roles,
        )));

        if (count($families) > 1) {
            throw new RoleRuleException(
                'role_family_mixed',
                __('messages.roles.role_family_mixed'),
            );
        }

        $family = $families[0];

        if (in_array($family, ['admin', 'student', 'external'], true) && count($roles) !== 1) {
            throw new RoleRuleException(
                'role_family_single_required',
                __('messages.roles.role_family_single_required'),
            );
        }
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<string>  $allowed
     */
    private function assertSubset(string $role, array $permissions, array $allowed): void
    {
        foreach ($permissions as $permission) {
            if (! in_array($permission, $allowed, true)) {
                throw $this->forbidden($role, $permission);
            }
        }
    }

    private function forbidden(string $role, string $permission): RoleRuleException
    {
        return new RoleRuleException(
            'role_permission_forbidden',
            __('messages.roles.permission_forbidden', [
                'role' => $role,
                'permission' => $permission,
            ]),
            [
                'role' => $role,
                'permission' => $permission,
            ],
        );
    }
}
