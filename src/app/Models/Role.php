<?php

declare(strict_types=1);

namespace App\Models;

use Spatie\Permission\Models\Role as SpatieRole;

/**
 * Spatie role with two extra attributes:
 * human label for the UI and a flag protecting the seeded roles.
 *
 * @property int $id
 * @property string $name
 * @property string $guard_name
 * @property string|null $label
 * @property bool $is_system
 */
class Role extends SpatieRole
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function displayLabel(): string
    {
        return $this->label ?? $this->name;
    }
}
