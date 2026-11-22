<?php

declare(strict_types=1);

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable([
    'name',
    'email',
    'password',
    'iin',
    'last_name',
    'first_name',
    'middle_name',
    'phone',
    'whatsapp',
    'telegram_username',
    'preferred_channel',
    'status',
    'auth_provider',
    'external_id',
    'must_change_password',
    'password_set_at',
    'faculty_id',
    'department_id',
    'group_id',
    'position',
    'academic_degree',
    'academic_title',
    'organization_name',
    'phone_verified_at',
    'telegram_verified_at',
    'role_changed_at',
    'role_change_reason',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /** @return HasMany<UserInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(UserInvitation::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_set_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'telegram_verified_at' => 'datetime',
            'role_changed_at' => 'datetime',
        ];
    }
}
