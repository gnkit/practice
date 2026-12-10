<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class StrictTypesTest extends TestCase
{
    public function test_every_application_file_declares_strict_types(): void
    {
        $files = array_merge(
            File::allFiles(base_path('app')),
            [
                new \SplFileInfo(base_path('routes/api.php')),
                new \SplFileInfo(base_path('routes/console.php')),
                new \SplFileInfo(base_path('routes/web.php')),
            ],
        );

        $missing = [];

        foreach ($files as $file) {
            if (! str_contains(File::get($file->getPathname()), 'declare(strict_types=1);')) {
                $missing[] = str_replace(base_path().'/', '', $file->getPathname());
            }
        }

        $this->assertSame([], $missing, 'These files must declare strict_types=1.');
    }
}
