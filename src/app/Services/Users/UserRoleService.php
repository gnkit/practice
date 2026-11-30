<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Exceptions\RoleRuleException;
use App\Models\Assignment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\Rbac\RoleCompatibility;
use App\Support\UserSessions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The only write path for changing a user's role set.
 *
 * Staff may combine several staff roles; student and external accounts keep
 * exactly one role. Every change is audited and revokes existing sessions.
 */
final class UserRoleService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RoleCompatibility $compatibility,
    ) {}

    /**
     * @param  list<string>  $roles
     */
    public function sync(
        User $actor,
        User $target,
        array $roles,
        string $reason,
        bool $confirm,
    ): User {
        $roles = array_values(array_unique($roles));
        sort($roles);
        $this->compatibility->assertRoleSet($roles);

        $before = $target->getRoleNames()->all();
        sort($before);

        // PUT stays idempotent: an unchanged role set is a successful no-op
        // and must not produce an audit record.
        if ($before === $roles) {
            return $target;
        }

        $removingStudent = in_array('student', $before, true)
            && ! in_array('student', $roles, true);

        $activeAssignments = $removingStudent
            ? $this->activeAssignments($target)
            : 0;

        if ($activeAssignments > 0 && ! $confirm) {
            throw new RoleRuleException(
                'active_practices',
                __('messages.users.active_practices'),
                ['active_assignments' => $activeAssignments],
                409,
            );
        }

        DB::transaction(function () use ($target, $roles, $removingStudent, $activeAssignments, $confirm, $actor, $before, $reason): void {
            $target->syncRoles($roles);

            if ($removingStudent) {
                $target->forceFill(['group_id' => null])->save();
            }

            UserSessions::revoke($target);

            $this->audit->log(
                $actor,
                'user.role_changed',
                $target,
                ['roles' => $before],
                [
                    'roles' => $roles,
                    'reason' => $reason,
                    'active_assignments' => $activeAssignments,
                    'confirmed' => $confirm,
                ],
            );
        });

        return $target->refresh();
    }

    private function activeAssignments(User $student): int
    {
        return Assignment::query()
            ->where('student_id', $student->id)
            ->where(function (Builder $query): void {
                $query->whereDoesntHave('diary')
                    ->orWhereHas('diary', fn (Builder $diary) => $diary->whereNull('final_grade'));
            })
            ->count();
    }
}
