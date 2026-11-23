<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Role;
use App\Support\Rbac\RoleCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Role */
class RoleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Role $role */
        $role = $this->resource;

        $permissions = $role->relationLoaded('permissions')
            ? $role->permissions->pluck('name')->sort()->values()->all()
            : $role->permissions()->pluck('name')->sort()->values()->all();

        return [
            'id' => $role->id,
            'name' => $role->name,
            'label' => RoleCatalog::label($role->name),
            'is_system' => RoleCatalog::isSystem($role->name),
            'users_count' => (int) $role->getAttribute('users_count'),
            'permissions' => $permissions,
        ];
    }
}
