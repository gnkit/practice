<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Enums\UserStatus;
use App\Exceptions\ApiConflictException;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\AccountInvitationService;
use App\Services\Auth\InitialPasswordService;
use App\Support\Rbac\RoleCompatibility;
use App\Support\UserSessions;
use Illuminate\Support\Facades\DB;

/**
 * Administrative user writes that own a transaction (creation, block,
 * unblock). Controllers keep authorize/Resource only.
 */
final class UserAdminService
{
    /** @var list<string> */
    private const PROFILE_FIELDS = [
        'last_name',
        'first_name',
        'middle_name',
        'email',
        'faculty_id',
        'department_id',
        'program_id',
        'program_group_id',
        'group_id',
        'institution_id',
        'course',
    ];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AccountInvitationService $invitations,
        private readonly InitialPasswordService $initialPassword,
        private readonly RoleCompatibility $compatibility,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $roles
     */
    public function create(array $data, array $roles, User $actor): User
    {
        sort($roles);
        unset($data['roles']);

        $this->compatibility->assertRoleSet($roles);

        $data['name'] = trim(implode(' ', array_filter([
            $data['last_name'] ?? null,
            $data['first_name'] ?? null,
            $data['middle_name'] ?? null,
        ])));

        return DB::transaction(function () use ($data, $roles, $actor): User {
            /** @var User $user */
            $user = User::query()->create($data);
            $user->forceFill([
                'status' => UserStatus::Active,
                'auth_provider' => 'local',
            ])->save();
            $this->initialPassword->apply($user);
            $user->syncRoles($roles);

            $this->audit->log($actor, 'user.created', $user, [], [
                'roles' => $roles,
                'iin' => $data['iin'],
            ]);

            return $user;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data, User $actor): User
    {
        $before = $user->only(self::PROFILE_FIELDS);

        $data['name'] = trim(implode(' ', array_filter([
            array_key_exists('last_name', $data) ? $data['last_name'] : $user->last_name,
            array_key_exists('first_name', $data) ? $data['first_name'] : $user->first_name,
            array_key_exists('middle_name', $data) ? $data['middle_name'] : $user->middle_name,
        ])));

        DB::transaction(function () use ($user, $data, $before, $actor): void {
            $user->update($data);

            $this->audit->log(
                $actor,
                'user.profile_updated',
                $user,
                $before,
                $user->only(self::PROFILE_FIELDS),
            );
        });

        return $user->refresh();
    }

    public function block(User $user, User $actor): void
    {
        if ($user->status === UserStatus::Blocked) {
            throw new ApiConflictException(
                'already_blocked',
                __('messages.users.already_blocked'),
            );
        }

        $previous = $user->status;

        DB::transaction(function () use ($user, $actor, $previous): void {
            $user->forceFill(['status' => UserStatus::Blocked])->save();
            UserSessions::revoke($user);
            $this->invitations->revokeAll($user, $actor, 'blocked');

            $this->audit->log(
                $actor,
                'user.blocked',
                $user,
                ['status' => $previous],
                ['status' => 'blocked'],
            );
        });
    }

    public function unblock(User $user, User $actor): void
    {
        if ($user->status !== UserStatus::Blocked) {
            throw new ApiConflictException(
                'not_blocked',
                __('messages.users.not_blocked'),
            );
        }

        $status = $user->password === null ? UserStatus::Pending : UserStatus::Active;

        DB::transaction(function () use ($user, $actor, $status): void {
            $user->forceFill(['status' => $status])->save();

            $this->audit->log(
                $actor,
                'user.unblocked',
                $user,
                ['status' => 'blocked'],
                ['status' => $status],
            );
        });
    }

    /**
     * Staff reset: return the account to the shared initial password, force a
     * change, drop every session and revoke outstanding links.
     */
    public function resetPassword(User $user, User $actor): void
    {
        DB::transaction(function () use ($user, $actor): void {
            $this->initialPassword->apply($user);
            UserSessions::revoke($user);
            $this->invitations->revokeAll($user, $actor, 'password_reset');

            $this->audit->log($actor, 'auth.password_reset_by_staff', $user);
        });
    }
}
