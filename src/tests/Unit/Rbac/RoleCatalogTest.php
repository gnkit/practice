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
            'dean',
            'department_head',
            'department_staff',
            'teacher',
            'student',
            'external_reviewer',
        ], array_keys(RoleCatalog::roles()));
    }
}
