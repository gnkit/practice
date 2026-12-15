<?php

declare(strict_types=1);

namespace Tests\Unit\Rbac;

use App\Exceptions\RoleRuleException;
use App\Support\Rbac\PermissionCatalog;
use App\Support\Rbac\RoleCompatibility;
use Tests\TestCase;

/**
 * 092 — server-driven matrix guardrails. Expected sets are pinned explicitly
 * as an independent oracle. The new staff diary writes (093/094) are part of
 * the staff-position expectation.
 */
final class RoleCompatibilityTest extends TestCase
{
    private RoleCompatibility $compatibility;

    protected function setUp(): void
    {
        parent::setUp();

        $this->compatibility = new RoleCompatibility;
    }

    /**
     * @return list<string>
     */
    private function expectedStaffPositionPermissions(): array
    {
        return [
            'assignments.manage',
            'diaries.extend_submission',
            'diaries.manage',
            'diaries.manage_past_submission',
            'diaries.regrade',
            'diaries.view',
            'diaries.view_all',
            'orders.approve',
            'orders.manage',
            'orders.register',
            'orders.view',
            'orders.view_all',
            'reference.view',
            'reports.export',
            'reports.view',
            'reports.view_all',
            'users.view',
            'users.view_all',
        ];
    }

    public function test_admin_may_grant_the_whole_catalog(): void
    {
        $this->assertSame(
            PermissionCatalog::names(),
            $this->compatibility->grantablePermissions('admin'),
        );
    }

    public function test_isolated_roles_may_only_receive_diaries_view(): void
    {
        foreach (['student', 'external_reviewer'] as $role) {
            $this->assertSame(['diaries.view'], $this->compatibility->grantablePermissions($role));
        }
    }

    public function test_teacher_gets_reads_but_no_admin_only_or_scoped_writes(): void
    {
        $this->assertSame([
            'diaries.view',
            'diaries.view_all',
            'orders.view',
            'orders.view_all',
            'reference.view',
            'reports.export',
            'reports.view',
            'reports.view_all',
            'users.view',
            'users.view_all',
        ], $this->compatibility->grantablePermissions('teacher'));
    }

    public function test_academic_office_cannot_be_combined_with_external_reviewer(): void
    {
        $this->expectException(RoleRuleException::class);

        $this->compatibility->assertRoleSet(['academic_office', 'external_reviewer']);
    }

    public function test_academic_office_may_be_combined_with_teacher(): void
    {
        $this->compatibility->assertRoleSet(['academic_office', 'teacher']);
        $this->assertTrue(true);
    }

    public function test_staff_positions_get_reads_and_scoped_writes(): void
    {
        $expected = $this->expectedStaffPositionPermissions();

        $this->assertSame($expected, $this->compatibility->grantablePermissions('dean'));
        $this->assertSame($expected, $this->compatibility->grantablePermissions('department_head'));
    }

    public function test_department_staff_can_receive_full_diary_management(): void
    {
        $grantable = $this->compatibility->grantablePermissions('department_staff');

        $this->assertContains('diaries.manage', $grantable);
        $this->assertContains('diaries.manage_past_submission', $grantable);
        $this->assertContains('diaries.regrade', $grantable);
        $this->assertContains('orders.manage', $grantable);
        $this->assertContains('assignments.manage', $grantable);
        $this->assertSame(
            $this->compatibility->grantablePermissions('dean'),
            $grantable,
        );
    }

    public function test_custom_staff_role_behaves_like_a_staff_position(): void
    {
        $this->assertSame(
            $this->compatibility->grantablePermissions('dean'),
            $this->compatibility->grantablePermissions('career_center'),
        );
    }

    public function test_custom_combinable_role_behaves_like_teacher(): void
    {
        config()->set('permissions.roles.mentor_combinable', [
            'label' => 'Наставник',
            'permissions' => ['diaries.view'],
            'combinable' => true,
        ]);

        $this->assertSame(
            $this->compatibility->grantablePermissions('teacher'),
            $this->compatibility->grantablePermissions('mentor_combinable'),
        );

        $this->assertFalse($this->compatibility->canGrant('mentor_combinable', 'orders.manage'));
        $this->assertTrue($this->compatibility->canGrant('mentor_combinable', 'diaries.view'));
    }

    public function test_can_grant_and_assert_allowed_agree_for_every_catalog_pair(): void
    {
        config()->set('permissions.roles.mentor_combinable', [
            'label' => 'Наставник',
            'permissions' => ['diaries.view'],
            'combinable' => true,
        ]);

        $roles = [
            'admin',
            'student',
            'external_reviewer',
            'teacher',
            'dean',
            'department_head',
            'department_staff',
            'career_center',
            'mentor_combinable',
        ];

        foreach ($roles as $role) {
            foreach (PermissionCatalog::names() as $permission) {
                $allowed = true;

                try {
                    $this->compatibility->assertAllowed($role, [$permission]);
                } catch (RoleRuleException $exception) {
                    $this->assertSame('role_permission_forbidden', $exception->errorCode);
                    $allowed = false;
                }

                $this->assertSame(
                    $allowed,
                    $this->compatibility->canGrant($role, $permission),
                    "canGrant({$role}, {$permission}) diverged from assertAllowed()",
                );
            }
        }
    }

    public function test_grantable_permissions_holds_only_sorted_catalog_keys(): void
    {
        foreach (['admin', 'teacher', 'department_staff'] as $role) {
            $grantable = $this->compatibility->grantablePermissions($role);
            $sorted = $grantable;
            sort($sorted);

            $this->assertSame($grantable, array_values(array_unique($grantable)));
            $this->assertSame([], array_values(array_diff($grantable, PermissionCatalog::names())));
            $this->assertSame($sorted, $grantable);
        }
    }

    public function test_assert_allowed_rejects_forbidden_permissions_with_code(): void
    {
        try {
            $this->compatibility->assertAllowed('teacher', ['diaries.view', 'diaries.manage']);
            $this->fail('Expected RoleRuleException was not thrown');
        } catch (RoleRuleException $exception) {
            $this->assertSame('role_permission_forbidden', $exception->errorCode);
            $this->assertSame(['role' => 'teacher', 'permission' => 'diaries.manage'], $exception->context);
        }
    }
}
