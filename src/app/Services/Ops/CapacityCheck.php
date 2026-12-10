<?php

declare(strict_types=1);

namespace App\Services\Ops;

use RuntimeException;

/**
 * Predicts the worst-case RAM footprint from the configured FPM/MySQL/import
 * profile. The reference profile in the spec was measured on the legacy host,
 * so the production release is gated by this calculation against the real
 * /proc/meminfo, not by a hardcoded host size.
 */
final class CapacityCheck
{
    private const OS_MB = 0.7 * 1024;

    private const MYSQL_OVERHEAD_MB = 0.5 * 1024;

    private const QUEUES_MB = 0.3 * 1024;

    private const CHILD_MB = 90.0;

    /**
     * @return array{total_mb: float, peak_mb: float, ratio: float, max_ratio: float}
     */
    public function evaluate(): array
    {
        $totalMb = $this->totalMemoryMb();
        $peakMb = self::peakMb(
            (int) config('ops.capacity.fpm_max_children', 16),
            (int) config('ops.capacity.mysql_buffer_pool_mb', 1536),
            (int) config('ops.capacity.import_memory_mb', 1024),
        );
        $maxRatio = (float) config('ops.capacity.max_ratio', 0.8);

        return [
            'total_mb' => $totalMb,
            'peak_mb' => $peakMb,
            'ratio' => $totalMb > 0 ? $peakMb / $totalMb : 1.0,
            'max_ratio' => $maxRatio,
        ];
    }

    public static function peakMb(int $children, int $bufferPoolMb, int $importMemoryMb): float
    {
        return self::OS_MB
            + max(0, $bufferPoolMb)
            + self::MYSQL_OVERHEAD_MB
            + max(0, $children) * self::CHILD_MB
            + self::QUEUES_MB
            + max(0, $importMemoryMb);
    }

    private function totalMemoryMb(): float
    {
        $path = (string) config('ops.capacity.meminfo_path', '/proc/meminfo');
        $contents = @file_get_contents($path);

        if (! is_string($contents)
            || preg_match('/^MemTotal:\s+(\d+)\s+kB$/m', $contents, $matches) !== 1) {
            throw new RuntimeException('Unable to read MemTotal from '.$path.'.');
        }

        return (int) $matches[1] / 1024;
    }
}
