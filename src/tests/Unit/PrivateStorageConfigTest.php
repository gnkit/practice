<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

final class PrivateStorageConfigTest extends TestCase
{
    public function test_private_disk_is_not_served_by_a_public_route(): void
    {
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
    }
}
