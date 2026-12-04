<?php

declare(strict_types=1);

namespace App\Support\Rbac;

/**
 * Read-only view over config/permissions.php groups.
 *
 * Permission names stay technical keys. Their human labels come from
 * lang/{ru,kk,en}/permissions.php, with the Russian config text as a fallback
 * for a newly added permission whose translation is not shipped yet.
 */
final class PermissionCatalog
{
    /**
     * @return array<string, array{label: string, permissions: array<string, string>}>
     */
    public static function groups(): array
    {
        /** @var array<string, array{label: string, permissions: array<string, string>}> $groups */
        $groups = config('permissions.groups', []);

        return $groups;
    }

    /**
     * Flat, sorted, unique list of every permission key in the catalog.
     *
     * The order is stable (sorted), so role resources and tests can compare
     * lists without worrying about config ordering.
     *
     * @return list<string>
     */
    public static function names(): array
    {
        $names = [];

        foreach (self::groups() as $group) {
            foreach (array_keys($group['permissions']) as $name) {
                $names[] = (string) $name;
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    public static function groupLabel(string $key): string
    {
        $translationKey = 'permissions.groups.'.$key;
        $label = __($translationKey);

        if (is_string($label) && $label !== $translationKey) {
            return $label;
        }

        $group = self::groups()[$key] ?? null;

        return is_array($group) ? (string) $group['label'] : $key;
    }

    public static function permissionLabel(string $name): string
    {
        $translationKey = 'permissions.items.'.$name;
        $label = __($translationKey);

        if (is_string($label) && $label !== $translationKey) {
            return $label;
        }

        foreach (self::groups() as $group) {
            if (array_key_exists($name, $group['permissions'])) {
                return (string) $group['permissions'][$name];
            }
        }

        return $name;
    }
}
