<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use App\Support\Rbac\RoleCatalog;
use Illuminate\Http\Request;

/**
 * The authenticated user's own payload: all assigned roles, the active role
 * and the permissions of that role only.
 */
final class AuthUserResource extends UserResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $user->loadMissing('roles.permissions');

        $active = $user->activeRole();

        return [
            ...parent::toArray($request),
            'active_role' => $active,
            'active_role_label' => $active === null ? null : RoleCatalog::label($active),
            'active_role_scope' => $active === null ? null : RoleCatalog::scope($active),
            'permissions' => $user->activeRolePermissions()
                ->pluck('name')
                ->sort()
                ->values()
                ->all(),
        ];
    }
}
