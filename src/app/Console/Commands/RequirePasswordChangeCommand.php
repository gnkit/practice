<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\UserStatus;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RequirePasswordChangeCommand extends Command
{
    protected $signature = 'users:require-password-change
        {--except-admin : Skip users with the admin role}
        {--role= : Limit to one role name}';

    protected $description = 'Force existing active users to change their password on the next login';

    public function handle(AuditLogger $audit): int
    {
        $query = User::query()
            ->where('status', UserStatus::Active->value)
            ->whereNotNull('password');

        if ((bool) $this->option('except-admin')) {
            $query->whereDoesntHave('roles', fn ($role) => $role->where('name', 'admin'));
        }

        $role = (string) $this->option('role');

        if ($role !== '') {
            $query->whereHas('roles', fn ($query) => $query->where('name', $role));
        }

        /** @var list<int> $ids */
        $ids = $query->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        if ($ids === []) {
            $this->info('No users to update.');

            return self::SUCCESS;
        }

        User::query()->whereIn('id', $ids)->update(['must_change_password' => true]);

        DB::table('sessions')->whereIn('user_id', $ids)->delete();

        $audit->record(null, 'auth.password_rotation_required', User::class, null, [], [
            'users' => count($ids),
            'except_admin' => (bool) $this->option('except-admin'),
            'role' => $role !== '' ? $role : null,
        ]);

        $this->info('Password change required for '.count($ids).' user(s).');

        return self::SUCCESS;
    }
}
