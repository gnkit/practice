<?php

declare(strict_types=1);

namespace Tests\Unit\I18n;

use App\Support\Rbac\PermissionCatalog;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

final class PermissionCatalogTest extends TestCase
{
    public function test_every_configured_group_and_permission_has_translations(): void
    {
        $missing = [];

        foreach (['ru', 'kk', 'en'] as $locale) {
            App::setLocale($locale);

            foreach (PermissionCatalog::groups() as $key => $group) {
                $groupKey = 'permissions.groups.'.$key;

                if (__($groupKey) === $groupKey) {
                    $missing[] = "{$locale}: {$groupKey}";
                }

                foreach (array_keys($group['permissions']) as $name) {
                    $permissionKey = 'permissions.items.'.$name;

                    if (__($permissionKey) === $permissionKey) {
                        $missing[] = "{$locale}: {$permissionKey}";
                    }
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_unknown_permission_falls_back_to_its_name(): void
    {
        App::setLocale('kk');

        $this->assertSame('ghost.permission', PermissionCatalog::permissionLabel('ghost.permission'));
        $this->assertSame('ghost', PermissionCatalog::groupLabel('ghost'));
    }
}
