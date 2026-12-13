<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserStatus;
use App\Support\Rbac\RoleCatalog;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Contracts\Permission as PermissionContract;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property-read string $full_name
 * @property int|null $course
 * @property string|null $position
 * @property string|null $degree
 * @property string|null $academic_title
 * @property UserStatus $status
 * @property Carbon|null $last_login_at
 * @property Carbon|null $password_changed_at
 */
#[Fillable([
    'name',
    'email',
    'password',
    'iin',
    'last_name',
    'first_name',
    'middle_name',
    'faculty_id',
    'department_id',
    'program_id',
    'program_group_id',
    'group_id',
    'institution_id',
    'course',
    'position',
    'degree',
    'academic_title',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * The role used for this request/session. It is not an Eloquent attribute:
     * it never touches the users table and is set by ResolveActiveRole or by
     * the login flow.
     */
    protected ?string $activeRole = null;

    /**
     * Permissions live under the "web" guard. Without this Spatie inspects
     * every guard bound to the model and would look for "sanctum" permissions.
     */
    public function guardName(): string
    {
        return 'web';
    }

    public function setActiveRole(?string $role): void
    {
        $this->activeRole = $role;
    }

    public function activeRole(): ?string
    {
        if ($this->activeRole !== null && $this->hasRole($this->activeRole)) {
            return $this->activeRole;
        }

        return $this->defaultActiveRole();
    }

    public function defaultActiveRole(): ?string
    {
        /** @var list<string> $roles */
        $roles = array_values(array_map(
            static fn (mixed $role): string => (string) $role,
            $this->getRoleNames()->all(),
        ));

        return RoleCatalog::defaultFor($roles);
    }

    /**
     * @return Collection<int, Permission>
     */
    public function activeRolePermissions(): Collection
    {
        $role = $this->activeRole();

        if ($role === null) {
            return new Collection;
        }

        $this->loadMissing('roles.permissions');

        $activeRole = $this->roles->firstWhere('name', $role);

        if (! $activeRole instanceof Role) {
            return new Collection;
        }

        return $activeRole->permissions;
    }

    /**
     * Permission checks resolve against the active role only. There is no
     * union fallback; direct permissions are not used either.
     */
    public function hasPermissionTo(mixed $permission, ?string $guardName = null): bool
    {
        $name = $permission instanceof PermissionContract ? $permission->name : $permission;

        if (! is_string($name)) {
            $stored = $this->getStoredPermission($permission);

            if (! $stored instanceof PermissionContract) {
                return false;
            }

            $name = $stored->name;
        }

        return $this->activeRolePermissions()->contains('name', $name);
    }

    /**
     * @return Collection<int, Permission>
     */
    public function getAllPermissions(): Collection
    {
        return $this->activeRolePermissions();
    }

    /** @return Attribute<string, string> */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim(implode(' ', array_filter([
            $this->last_name,
            $this->first_name,
            $this->middle_name,
        ]))) ?: (string) $this->name);
    }

    /** @return HasMany<UserInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class);
    }

    /** @return BelongsTo<Faculty, $this> */
    public function faculty(): BelongsTo
    {
        return $this->belongsTo(Faculty::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<Program, $this> */
    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** @return BelongsTo<ProgramGroup, $this> */
    public function programGroup(): BelongsTo
    {
        return $this->belongsTo(ProgramGroup::class);
    }

    /** @return BelongsTo<Group, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => UserStatus::class,
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'password_changed_at' => 'datetime',
            'must_change_password' => 'boolean',
        ];
    }
}
