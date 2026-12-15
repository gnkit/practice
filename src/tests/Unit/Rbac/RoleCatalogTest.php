<?php

declare(strict_types=1);

namespace Tests\Unit\Rbac;

use App\Support\Rbac\RoleCatalog;
use Tests\TestCase;

final class RoleCatalogTest extends TestCase
{
    public function test_system_roles_belong_to_their_families(): void
    {
        $this->assertSame('admin', RoleCatalog::family('admin'));
        $this->assertSame('student', RoleCatalog::family('student'));
        $this->assertSame('external', RoleCatalog::family('external_reviewer'));
        $this->assertSame('staff', RoleCatalog::family('dean'));
        $this->assertSame('staff', RoleCatalog::family('department_head'));
        $this->assertSame('staff', RoleCatalog::family('department_staff'));
        $this->assertSame('staff', RoleCatalog::family('teacher'));
    }

    public function test_custom_roles_are_staff(): void
    {
        $this->assertSame('staff', RoleCatalog::family('career_center'));
        $this->assertFalse(RoleCatalog::isSystem('career_center'));
    }

    public function test_the_system_role_set_is_the_target_set(): void
    {
        $this->assertSame([
            'admin',
            'rector',
            'vice_rector',
            'dean',
            'department_head',
            'department_staff',
            'academic_office',
            'teacher',
            'student',
            'external_reviewer',
        ], array_keys(RoleCatalog::roles()));
    }

    public function test_scope_follows_the_role(): void
    {
        $this->assertSame('global', RoleCatalog::scope('admin'));
        $this->assertSame('global', RoleCatalog::scope('rector'));
        $this->assertSame('global', RoleCatalog::scope('vice_rector'));
        $this->assertSame('faculty', RoleCatalog::scope('dean'));
        $this->assertSame('department', RoleCatalog::scope('department_head'));
        $this->assertSame('department', RoleCatalog::scope('department_staff'));
        $this->assertSame('placement', RoleCatalog::scope('teacher'));
        $this->assertSame('placement', RoleCatalog::scope('career_center'));
    }

    public function test_only_teacher_and_external_are_combinable(): void
    {
        $this->assertTrue(RoleCatalog::combinable('teacher'));
        $this->assertTrue(RoleCatalog::combinable('external_reviewer'));
        $this->assertFalse(RoleCatalog::combinable('dean'));
        $this->assertFalse(RoleCatalog::combinable('department_head'));
        $this->assertFalse(RoleCatalog::combinable('department_staff'));
        $this->assertFalse(RoleCatalog::combinable('career_center'));
    }

    public function test_default_role_follows_the_config_order(): void
    {
        $this->assertSame('department_head', RoleCatalog::defaultFor(['teacher', 'department_head']));
        $this->assertSame('dean', RoleCatalog::defaultFor(['teacher', 'dean']));
        $this->assertSame('teacher', RoleCatalog::defaultFor(['external_reviewer', 'teacher']));
        $this->assertSame('career_center', RoleCatalog::defaultFor(['career_center']));
    }
}
