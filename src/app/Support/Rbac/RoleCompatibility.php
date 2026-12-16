<?php

declare(strict_types=1);

namespace App\Support\Rbac;

use App\Enums\UserStatus;
use App\Exceptions\RoleRuleException;
use App\Models\User;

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
     * `diaries.extend_submission` is the narrow window-only write (093): it
     * never grants check/return/publish or date edits.
     *
     * @var list<string>
     */
    public const STAFF_POSITION_WRITE = [
        'orders.manage',
        'orders.approve',
        'orders.register',
        'assignments.manage',
        'diaries.manage',
        'diaries.extend_submission',
        'diaries.manage_past_submission',
        'diaries.regrade',
    ];

    /** @var list<string> */
    public const ADMIN_ONLY_WRITE = [
        'orders.revert_sign',
        'reference.manage',
        'users.manage',
        'users.import',
        'roles.manage',
    ];

    /** @var list<string> */
    public const ADMIN_ONLY_READ = ['roles.view', 'audit.view'];

    /**
     * Single source of truth for whether a role may receive a permission.
     * Both the matrix guard (`assertAllowed`) and the UI-facing
     * `grantablePermissions` derive from this evaluator, so the server check
     * and the SPA matrix can never drift apart (092).
     */
    public function canGrant(string $role, string $permission): bool
    {
        if ($role === 'admin') {
            return true;
        }

        $family = RoleCatalog::family($role);

        // Student and external accounts exist only to read their diaries.
        if (in_array($family, ['student', 'external'], true)) {
            return in_array($permission, self::ISOLATED_ALLOWED, true);
        }

        if (in_array($permission, [...self::ADMIN_ONLY_WRITE, ...self::ADMIN_ONLY_READ], true)) {
            return false;
        }

        // Scoped writes stay with staff positions; combinable hats (teacher)
        // and isolated families never receive them.
        if (in_array($permission, self::STAFF_POSITION_WRITE, true)
            && ! $this->isStaffPosition($role)) {
            return false;
        }

        return true;
    }

    /**
     * The permissions the matrix UI may offer for a role: catalog keys only,
     * sorted, unknown keys excluded (092).
     *
     * @return list<string>
     */
    public function grantablePermissions(string $role): array
    {
        return array_values(array_filter(
            PermissionCatalog::names(),
            fn (string $permission): bool => $this->canGrant($role, $permission),
        ));
    }

    /**
     * @param  list<string>  $permissions
     */
    public function assertAllowed(string $role, array $permissions): void
    {
        foreach (array_values(array_unique($permissions)) as $permission) {
            if (! $this->canGrant($role, $permission)) {
                throw $this->forbidden($role, $permission);
            }
        }
    }

    private function isStaffPosition(string $role): bool
    {
        return RoleCatalog::family($role) === 'staff'
            && ! RoleCatalog::combinable($role);
    }

    /**
     * A reviewer account may join a diary only when it is a standalone active
     * external reviewer: no staff position, no teacher hat, no pending/blocked
     * status (111, P2-6).
     */
    public static function isPureExternal(User $user): bool
    {
        $roles = $user->getRoleNames()->all();
        sort($roles);

        return $roles === ['external_reviewer'] && $user->status === UserStatus::Active;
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

        // The academic office is university staff only; an external reviewer
        // hat cannot be combined with it (spec 119 decision).
        if (in_array('academic_office', $roles, true)
            && in_array('external_reviewer', $roles, true)) {
            throw new RoleRuleException(
                'role_family_mixed',
                __('messages.roles.role_family_mixed'),
            );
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
