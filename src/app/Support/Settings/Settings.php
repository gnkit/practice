<?php

declare(strict_types=1);

namespace App\Support\Settings;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Typed access to application settings.
 *
 * Definitions (label, type, default, validation) live in config/settings.php;
 * only the current value is stored in the `settings` table.
 */
final class Settings
{
    private const CACHE_KEY = 'practice.settings.values';

    /**
     * @return array<string, string|null>
     */
    public static function raw(): array
    {
        /** @var array<string, string|null> $values */
        $values = Cache::rememberForever(self::CACHE_KEY, static function (): array {
            /** @var array<string, string|null> $stored */
            $stored = Setting::query()->pluck('value', 'key')->all();

            return $stored;
        });

        return $values;
    }

    public static function get(string $key, mixed $fallback = null): mixed
    {
        $definition = self::definition($key);

        if ($definition === null) {
            return $fallback;
        }

        $raw = self::raw()[$key] ?? null;

        if ($raw === null) {
            return $definition['default'] ?? $fallback;
        }

        return self::cast((string) ($definition['type'] ?? 'string'), $raw);
    }

    public static function int(string $key, int $fallback = 0): int
    {
        $value = self::get($key, $fallback);

        return is_numeric($value) ? (int) $value : $fallback;
    }

    public static function bool(string $key, bool $fallback = false): bool
    {
        $value = self::get($key, $fallback);

        return is_bool($value) ? $value : $fallback;
    }

    public static function set(string $key, mixed $value): void
    {
        Setting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => self::stringify($value)],
        );

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, array{label: string, hint?: string, type: string, default: mixed, rules: list<string>}>
     */
    public static function definitions(): array
    {
        /** @var array<string, array{label: string, hint?: string, type: string, default: mixed, rules: list<string>}> $flat */
        $flat = [];

        /** @var array<string, array{label: string, settings: array<string, array<string, mixed>>}> $groups */
        $groups = config('settings.groups', []);

        foreach ($groups as $group) {
            foreach ($group['settings'] as $key => $definition) {
                /** @var array{label: string, hint?: string, type: string, default: mixed, rules: list<string>} $definition */
                $flat[$key] = $definition;
            }
        }

        return $flat;
    }

    /**
     * @return array{label: string, hint?: string, type: string, default: mixed, rules: list<string>}|null
     */
    public static function definition(string $key): ?array
    {
        return self::definitions()[$key] ?? null;
    }

    public static function exists(string $key): bool
    {
        return self::definition($key) !== null;
    }

    public static function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    private static function cast(string $type, string $value): mixed
    {
        return match ($type) {
            'int' => (int) $value,
            'bool' => $value === '1' || $value === 'true',
            'json' => json_decode($value, true),
            default => $value,
        };
    }

    private static function stringify(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? '1' : '0',
            is_array($value) => (string) json_encode($value, JSON_UNESCAPED_UNICODE),
            $value === null => '',
            default => (string) $value,
        };
    }
}
