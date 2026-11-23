<?php

declare(strict_types=1);

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Plain Spatie role. Display labels and the "system" flag are derived from
 * config/permissions.php, so the package table stays untouched.
 *
 * @property int $id
 * @property string $name
 * @property string $guard_name
 */
class Role extends SpatieRole
{
    //
}
