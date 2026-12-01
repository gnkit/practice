<?php

declare(strict_types=1);

namespace Tests\Unit\Rbac;

use App\Support\Rbac\PermissionCatalog;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class PermissionCoverageTest extends TestCase
{
    public function test_every_catalog_permission_is_checked_and_every_check_exists(): void
    {
        /** @var list<string> $catalog */
        $catalog = [];

        foreach (PermissionCatalog::groups() as $group) {
            foreach (array_keys($group['permissions']) as $permission) {
                $catalog[] = $permission;
            }
        }

        $source = '';

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $source .= "\n".$file->getContents();
        }

        preg_match_all("/can\(\s*'([a-z_]+\.[a-z_]+)'/", $source, $matches);

        /** @var list<string> $used */
        $used = array_values(array_unique($matches[1]));

        sort($catalog);
        sort($used);

        $this->assertSame([], array_values(array_diff($catalog, $used)), 'Catalog permissions without a can() check');
        $this->assertSame([], array_values(array_diff($used, $catalog)), 'can() checks outside the permission catalog');
    }
}
