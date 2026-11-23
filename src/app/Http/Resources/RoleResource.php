<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Role;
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
            'label' => $role->displayLabel(),
            'is_system' => (bool) $role->is_system,
            'users_count' => (int) $role->getAttribute('users_count'),
            'permissions' => $permissions,
        ];
    }
}
