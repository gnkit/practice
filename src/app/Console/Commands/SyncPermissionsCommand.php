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
 * Existing custom grants are never removed unless --prune is explicitly used,
 * so an admin's matrix survives a normal sync.
 */
class SyncPermissionsCommand extends Command
{
    protected $signature = 'practice:sync-permissions
        {--role=* : Limit to the given system roles}
        {--prune : Remove permissions that are absent from the role defaults}
        {--dry-run : Show changes without writing}';

    protected $description = 'Add missing default permissions to system roles; --prune also removes extras';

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
        $prune = (bool) $this->option('prune');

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
            $extra = $prune ? array_values(array_diff($existing, $target)) : [];

            if ($missing === [] && $extra === []) {
                $this->line($name.': nothing to change');

                continue;
            }

            if ($this->option('dry-run')) {
                $parts = [];

                if ($missing !== []) {
                    $parts[] = 'would add '.implode(', ', $missing);
                }

                if ($extra !== []) {
                    $parts[] = 'would remove '.implode(', ', $extra);
                }

                $this->line($name.': '.implode('; ', $parts));

                continue;
            }

            if ($prune) {
                // Deliberate reset to the code defaults: only the system role
                // itself is touched, and the removal is audited below.
                $role->syncPermissions($target);
            } else {
                $role->givePermissionTo($missing);
            }

            $changed++;

            $after = [
                'added' => $missing,
                'source' => $prune ? 'practice:sync-permissions --prune' : 'practice:sync-permissions',
            ];

            if ($prune) {
                $after['removed'] = $extra;
                $after['pruned'] = true;
            }

            $audit->log(null, 'role.permissions_updated', $role, [], $after);

            $parts = [];

            if ($missing !== []) {
                $parts[] = 'added '.implode(', ', $missing);
            }

            if ($extra !== []) {
                $parts[] = 'removed '.implode(', ', $extra);
            }

            $this->line($name.': '.implode('; ', $parts));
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
