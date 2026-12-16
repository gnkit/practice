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
 * Adds new default permissions from config/permissions.php to system roles.
 * On existing roles only permissions created in this run (new catalog keys)
 * are granted, so a permission an admin revoked through the matrix is not
 * restored. Missing system roles are created with their defaults. Explicit
 * --prune resets a role to its code defaults; --dry-run changes nothing.
 */
class SyncPermissionsCommand extends Command
{
    protected $signature = 'practice:sync-permissions
        {--role=* : Limit to the given system roles}
        {--prune : Remove permissions that are absent from the role defaults}
        {--dry-run : Show changes without writing}';

    protected $description = 'Add newly introduced default permissions to system roles; --prune also removes extras';

    public function handle(AuditLogger $audit): int
    {
        // The catalog may have been changed by a data migration or a deploy;
        // Spatie caches permission names and would otherwise try to insert a
        // permission that already exists.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        /** @var list<string> $existingPermissions */
        $existingPermissions = Permission::query()
            ->where('guard_name', 'web')
            ->pluck('name')
            ->map(static fn (mixed $name): string => (string) $name)
            ->all();

        $all = $this->ensurePermissionsExist();
        /** @var list<string> $newPermissions */
        $newPermissions = array_values(array_diff($all, $existingPermissions));

        $catalog = RoleCatalog::roles();
        $dryRun = (bool) $this->option('dry-run');
        $prune = (bool) $this->option('prune');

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

            $role = Role::query()->where('name', $name)->where('guard_name', 'web')->first();
            $roleCreated = $role === null;

            if (! $role instanceof Role) {
                $role = new Role;
                $role->name = $name;
                $role->guard_name = 'web';
            }

            $defaults = $definition['permissions'];
            $target = is_string($defaults) ? $all : $defaults;

            /** @var list<string> $existing */
            $existing = $roleCreated
                ? []
                : $role->permissions()
                    ->pluck('name')
                    ->map(static fn (mixed $permission): string => (string) $permission)
                    ->all();

            // Existing roles receive only permissions newly added to the
            // catalog in this run; revoked defaults are left alone unless the
            // operator explicitly asks for a prune/reset.
            $grantable = ($prune || $roleCreated)
                ? $target
                : array_values(array_intersect($target, $newPermissions));

            $missing = array_values(array_diff($grantable, $existing));
            $extra = $prune ? array_values(array_diff($existing, $target)) : [];

            if (! $roleCreated && $missing === [] && $extra === []) {
                $this->line($name.': nothing to change');

                continue;
            }

            if ($dryRun) {
                $parts = [];

                if ($roleCreated) {
                    $parts[] = 'would create role';
                }

                if ($missing !== []) {
                    $parts[] = 'would add '.implode(', ', $missing);
                }

                if ($extra !== []) {
                    $parts[] = 'would remove '.implode(', ', $extra);
                }

                $this->line($name.': '.implode('; ', $parts));

                continue;
            }

            if ($roleCreated) {
                $role->save();
            }

            if ($prune) {
                // Deliberate reset to the code defaults: only the system role
                // itself is touched, and the removal is audited below.
                $role->syncPermissions($target);
            } elseif ($missing !== []) {
                $role->givePermissionTo($missing);
            }

            $changed++;

            $after = [
                'added' => $missing,
                'source' => $prune ? 'practice:sync-permissions --prune' : 'practice:sync-permissions',
            ];

            if ($roleCreated) {
                $after['role_created'] = true;
            }

            if ($prune) {
                $after['removed'] = $extra;
                $after['pruned'] = true;
            }

            $audit->log(null, 'role.permissions_updated', $role, [], $after);

            $parts = [];

            if ($roleCreated) {
                $parts[] = 'created role';
            }

            if ($missing !== []) {
                $parts[] = 'added '.implode(', ', $missing);
            }

            if ($extra !== []) {
                $parts[] = 'removed '.implode(', ', $extra);
            }

            $this->line($name.': '.implode('; ', $parts));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        if ($dryRun) {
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
