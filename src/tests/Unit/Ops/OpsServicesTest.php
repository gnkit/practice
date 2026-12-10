<?php

declare(strict_types=1);

namespace Tests\Unit\Ops;

use App\Services\Ops\CapacityCheck;
use App\Services\Ops\PhpConfigGuard;
use Tests\TestCase;

class OpsServicesTest extends TestCase
{
    public function test_peak_contains_every_profile_component(): void
    {
        $peak = CapacityCheck::peakMb(16, 1536, 1024);

        $this->assertEqualsWithDelta(5536, $peak, 0.01);
    }

    public function test_memory_limit_violation_is_detected(): void
    {
        $previous = (string) ini_get('memory_limit');
        ini_set('memory_limit', '1024M');

        try {
            $this->assertContains('memory_limit', (new PhpConfigGuard)->violations());
        } finally {
            ini_set('memory_limit', $previous);
        }
    }

    public function test_unlimited_memory_is_a_violation(): void
    {
        $previous = (string) ini_get('memory_limit');
        ini_set('memory_limit', '-1');

        try {
            $this->assertContains('memory_limit', (new PhpConfigGuard)->violations());
        } finally {
            ini_set('memory_limit', $previous);
        }
    }

    public function test_long_execution_time_and_display_errors_are_violations(): void
    {
        $previousTime = (string) ini_get('max_execution_time');
        $previousDisplay = (string) ini_get('display_errors');

        ini_set('max_execution_time', '3000');
        ini_set('display_errors', '1');

        try {
            $violations = (new PhpConfigGuard)->violations();

            $this->assertContains('max_execution_time', $violations);
            $this->assertContains('display_errors', $violations);
        } finally {
            ini_set('max_execution_time', $previousTime);
            ini_set('display_errors', $previousDisplay);
        }
    }
}
