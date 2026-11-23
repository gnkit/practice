<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use App\Support\Rbac\RoleCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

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

        /** @var Carbon|null $roleChangedAt */
        $roleChangedAt = $user->role_changed_at;

        return [
            'id' => $user->id,
            'iin' => $user->iin,
            'last_name' => $user->last_name,
            'first_name' => $user->first_name,
            'middle_name' => $user->middle_name,
            'full_name' => trim(implode(' ', array_filter([
                $user->last_name,
                $user->first_name,
                $user->middle_name,
            ]))),
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status,
            'auth_provider' => $user->auth_provider,
            'must_change_password' => (bool) $user->must_change_password,
            'position' => $user->position,
            'organization_name' => $user->organization_name,
            'role_changed_at' => $roleChangedAt?->toIso8601String(),
            'role_change_reason' => $user->role_change_reason,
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
            'group' => $this->whenLoaded('group', fn (): ?array => $user->group === null ? null : [
                'id' => $user->group->id,
                'name' => $user->group->name_ru,
                'code' => $user->group->code,
            ]),
            'department' => $this->whenLoaded('department', fn (): ?array => $user->department === null ? null : [
                'id' => $user->department->id,
                'name' => $user->department->name_ru,
            ]),
            'faculty' => $this->whenLoaded('faculty', fn (): ?array => $user->faculty === null ? null : [
                'id' => $user->faculty->id,
                'name' => $user->faculty->name_ru,
            ]),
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
