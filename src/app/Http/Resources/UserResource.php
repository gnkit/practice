<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use App\Support\Rbac\RoleCatalog;
use App\Support\UserPlacement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $placement = ['group' => null, 'department' => null, 'faculty' => null];
        $hasPlacement = $user->relationLoaded('group')
            || $user->relationLoaded('department')
            || $user->relationLoaded('faculty');

        if ($hasPlacement) {
            $placement = UserPlacement::context($user);
        }

        return [
            'id' => $user->id,
            'iin' => $user->iin,
            'last_name' => $user->last_name,
            'first_name' => $user->first_name,
            'middle_name' => $user->middle_name,
            'full_name' => $user->full_name,
            'email' => $user->email,
            'status' => $user->status,
            'auth_provider' => $user->auth_provider,
            'must_change_password' => (bool) $user->must_change_password,
            'created_at' => $user->created_at?->toIso8601String(),
            'roles' => $user->relationLoaded('roles')
                ? $user->roles->pluck('name')->values()
                : [],
            // Human labels for the user's own roles, so the SPA does not keep
            // its own copy of config/permissions.php labels.
            'role_labels' => $user->relationLoaded('roles')
                ? $user->getRoleNames()
                    ->mapWithKeys(fn (string $name): array => [$name => RoleCatalog::label($name)])
                    ->all()
                : [],
            'permissions' => $user->getAllPermissions()
                ->pluck('name')
                ->sort()
                ->values()
                ->all(),
            'group' => $hasPlacement
                ? ($placement['group'] === null ? null : [
                    'id' => $placement['group']->id,
                    'name' => $placement['group']->name_ru,
                    'code' => $placement['group']->code,
                ])
                : $this->whenLoaded('group'),
            'department' => $hasPlacement
                ? ($placement['department'] === null ? null : [
                    'id' => $placement['department']->id,
                    'name' => $placement['department']->name_ru,
                ])
                : $this->whenLoaded('department'),
            'faculty' => $hasPlacement
                ? ($placement['faculty'] === null ? null : [
                    'id' => $placement['faculty']->id,
                    'name' => $placement['faculty']->name_ru,
                ])
                : $this->whenLoaded('faculty'),
            'scopes' => $this->whenLoaded('scopes', fn (): array => $user->scopes
                ->map(static fn ($scope): array => [
                    'id' => $scope->id,
                    'scope_type' => $scope->scope_type,
                    'scope_id' => $scope->scope_id,
                ])
                ->values()
                ->all()),
        ];
    }
}
