<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Role;
use App\Services\AuditLogger;
use App\Support\Rbac\RoleCatalog;
use Illuminate\Console\Command;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds missing permissions from config/permissions.php to existing roles.
 * Existing custom grants are never removed, so an admin's matrix survives.
 */
class SyncPermissionsCommand extends Command
{
    protected $signature = 'practice:sync-permissions
        {--role=* : Limit to the given system roles}
        {--dry-run : Show missing permissions without writing}';

    protected $description = 'Add missing default permissions to existing system roles without removing custom ones';

    public function handle(AuditLogger $audit): int
    {
        // The catalog may have been changed by a data migration or a deploy;
        // Spatie caches permission names and would otherwise try to insert a
        // permission that already exists.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $all = $this->ensurePermissionsExist();
        $catalog = RoleCatalog::roles();

        /** @var list<string> $requested */
        $requested = $this->option('role');
        $names = $requested !== [] ? $requested : array_keys($catalog);

        $changed = 0;

        foreach ($names as $name) {
            $definition = $catalog[$name] ?? null;

            if ($definition === null) {
                $this->error('Unknown system role: '.$name);

                return self::FAILURE;
            }

            /** @var Role $role */
            $role = Role::findOrCreate($name, 'web');

            $defaults = $definition['permissions'];
            $target = is_string($defaults) ? $all : $defaults;

            /** @var list<string> $existing */
            $existing = $role->permissions()->pluck('name')->map(static fn (mixed $permission): string => (string) $permission)->all();
            $missing = array_values(array_diff($target, $existing));

            if ($missing === []) {
                $this->line($name.': nothing to add');

                continue;
            }

            if ($this->option('dry-run')) {
                $this->line($name.': would add '.implode(', ', $missing));

                continue;
            }

            $role->givePermissionTo($missing);
            $changed++;

            $audit->log(null, 'role.permissions_updated', $role, [], [
                'added' => $missing,
                'source' => 'practice:sync-permissions',
            ]);

            $this->line($name.': added '.implode(', ', $missing));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if ($this->option('dry-run')) {
            $this->info('Dry run complete. Nothing was changed.');

            return self::SUCCESS;
        }

        $this->info('Roles updated: '.$changed);

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function ensurePermissionsExist(): array
    {
        /** @var array<string, array{label: string, permissions: array<string, string>}> $groups */
        $groups = config('permissions.groups', []);
        $names = [];

        foreach ($groups as $group) {
            foreach (array_keys($group['permissions']) as $permission) {
                Permission::findOrCreate($permission, 'web');
                $names[] = $permission;
            }
        }

        return $names;
    }
}
