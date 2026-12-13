<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use App\Support\LocalizedName;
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
            || $user->relationLoaded('program')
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
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'password_changed_at' => $user->password_changed_at?->toIso8601String(),
            'course' => $user->course,
            'position' => $user->position,
            'degree' => $user->degree,
            'academic_title' => $user->academic_title,
            'program_id' => $user->program_id,
            'program_group_id' => $user->program_group_id,
            'institution_id' => $user->institution_id,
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
            'group' => $hasPlacement
                ? ($placement['group'] === null ? null : [
                    'id' => $placement['group']->id,
                    'name' => LocalizedName::resolve(
                        $placement['group']->name_ru,
                        $placement['group']->name_kk,
                        $placement['group']->name_en,
                    ),
                    'code' => $placement['group']->code,
                ])
                : $this->whenLoaded('group'),
            'department' => $hasPlacement
                ? ($placement['department'] === null ? null : [
                    'id' => $placement['department']->id,
                    'name' => LocalizedName::resolve(
                        $placement['department']->name_ru,
                        $placement['department']->name_kk,
                        $placement['department']->name_en,
                    ),
                ])
                : $this->whenLoaded('department'),
            'faculty' => $hasPlacement
                ? ($placement['faculty'] === null ? null : [
                    'id' => $placement['faculty']->id,
                    'name' => LocalizedName::resolve(
                        $placement['faculty']->name_ru,
                        $placement['faculty']->name_kk,
                        $placement['faculty']->name_en,
                    ),
                ])
                : $this->whenLoaded('faculty'),
            'program' => $this->whenLoaded('program', fn (): ?array => $user->program === null ? null : [
                'id' => $user->program->id,
                'code' => $user->program->code,
                'name' => LocalizedName::resolve(
                    $user->program->name_ru,
                    $user->program->name_kk,
                    $user->program->name_en,
                ),
            ]),
            'program_group' => $this->whenLoaded('programGroup', fn (): ?array => $user->programGroup === null ? null : [
                'id' => $user->programGroup->id,
                'code' => $user->programGroup->code,
                'name' => LocalizedName::resolve(
                    $user->programGroup->name_ru,
                    $user->programGroup->name_kk,
                    $user->programGroup->name_en,
                ),
            ]),
            'institution' => $this->whenLoaded('institution', fn (): ?array => $user->institution === null ? null : [
                'id' => $user->institution->id,
                'name' => $user->institution->name,
            ]),
        ];
    }
}
