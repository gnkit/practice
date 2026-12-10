<?php

declare(strict_types=1);

namespace App\Services\Ops;

/**
 * PHP settings are part of the security boundary: a stack trace or an
 * unbounded request time in production is a vulnerability, not a preference.
 * The same rules are checked at boot (FPM) and by `ops:check` (CLI).
 */
final class PhpConfigGuard
{
    /**
     * @return list<string>
     */
    public function violations(): array
    {
        $violations = [];

        if ($this->iniBool('expose_php')) {
            $violations[] = 'expose_php';
        }

        if ($this->iniBool('display_errors')) {
            $violations[] = 'display_errors';
        }

        $maxExecution = $this->iniInt('max_execution_time');

        if ($maxExecution > 120) {
            $violations[] = 'max_execution_time';
        }

        $memoryLimit = $this->memoryLimitMb();

        if ($memoryLimit !== null && $memoryLimit > 512) {
            $violations[] = 'memory_limit';
        }

        return $violations;
    }

    public static function isFpm(): bool
    {
        return PHP_SAPI === 'fpm-fcgi';
    }

    private function iniBool(string $key): bool
    {
        return filter_var(ini_get($key), FILTER_VALIDATE_BOOL);
    }

    private function iniInt(string $key): int
    {
        $value = ini_get($key);

        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * `-1` means unlimited and is the most dangerous value of all, so it is
     * treated as exceeding every finite budget.
     */
    private function memoryLimitMb(): ?int
    {
        $value = trim((string) ini_get('memory_limit'));

        if ($value === '') {
            return null;
        }

        if ($value === '-1') {
            return PHP_INT_MAX;
        }

        $unit = strtolower(substr($value, -1));
        $number = (int) $value;

        return match ($unit) {
            'g' => $number * 1024,
            'm' => $number,
            'k' => (int) ceil($number / 1024),
            default => $number > 0 ? (int) ceil($number / 1_048_576) : null,
        };
    }
}
