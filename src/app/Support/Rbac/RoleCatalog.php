<?php

declare(strict_types=1);

namespace App\Support\Rbac;

/**
 * Read-only view over config/permissions.php.
 *
 * Nothing here is stored in the database: Spatie keeps only role and
 * permission names, all human labels and the "system" flag come from config.
 */
final class RoleCatalog
{
    /**
     * @return array<string, array{label: string, permissions: list<string>|string}>
     */
    public static function roles(): array
    {
        /** @var array<string, array{label: string, permissions: list<string>|string}> $roles */
        $roles = config('permissions.roles', []);

        return $roles;
    }

    public static function isSystem(string $name): bool
    {
        return array_key_exists($name, self::roles());
    }

    public static function family(string $name): string
    {
        foreach (self::families() as $family => $roles) {
            if (in_array($name, $roles, true)) {
                return $family;
            }
        }

        return 'staff';
    }

    /**
     * @return array<string, list<string>>
     */
    public static function families(): array
    {
        /** @var array<string, list<string>> $families */
        $families = config('permissions.families', []);

        return $families;
    }

    public static function label(string $name): string
    {
        $key = 'roles.'.$name;
        $label = __($key);

        if (is_string($label) && $label !== $key) {
            return $label;
        }

        $role = self::roles()[$name] ?? null;

        return is_array($role) ? (string) $role['label'] : $name;
    }
}
