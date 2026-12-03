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

    /**
     * Writes that a staff position may receive; actual rows are scoped in
     * DataScope/policies (assignments/diaries) or permission-only (orders).
     *
     * @var list<string>
     */
    public const STAFF_POSITION_WRITE = [
        'orders.manage',
        'assignments.manage',
        'diaries.manage',
    ];

    /** @var list<string> */
    public const ADMIN_ONLY_WRITE = [
        'reference.manage',
        'users.manage',
        'users.import',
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

        // Department staff keep the diary read-only even if the matrix tries
        // to grant the write permission back (084).
        if ($role === 'department_staff' && in_array('diaries.manage', $permissions, true)) {
            throw $this->forbidden($role, 'diaries.manage');
        }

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

            $scoped = array_values(array_intersect($permissions, self::STAFF_POSITION_WRITE));

            if ($scoped !== [] && ! $this->isStaffPosition($role)) {
                throw $this->forbidden($role, $scoped[0]);
            }
        }
    }

    private function isStaffPosition(string $role): bool
    {
        return RoleCatalog::family($role) === 'staff'
            && ! RoleCatalog::combinable($role);
    }

    /**
     * Validates a role set before assignment: admin/student stay isolated and
     * single; staff/external allow one position plus combinable teacher and/or
     * external reviewer (ADR-043).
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

        // Admin and student are account types, not a hat: exactly one role,
        // never mixed with staff or external.
        if (in_array('admin', $roles, true) || in_array('student', $roles, true)) {
            if (count($roles) !== 1) {
                throw new RoleRuleException(
                    'role_family_mixed',
                    __('messages.roles.role_family_mixed'),
                );
            }

            return;
        }

        // Staff positions are exclusive; teacher and external are hats that
        // can be added to one position (or stand alone together).
        $positions = array_values(array_filter(
            $roles,
            fn (string $role): bool => $this->isStaffPosition($role),
        ));

        if (count($positions) > 1) {
            throw new RoleRuleException(
                'role_position_conflict',
                __('messages.roles.role_position_conflict'),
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
