<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class CreateAdminCommand extends Command
{
    protected $signature = 'practice:create-admin
        {iin : 12-digit IIN}
        {--name= : Display name; localized default when omitted}
        {--password= : Optional password; generated when omitted}';

    protected $description = 'Create or update the administrator account and force a password change on first login';

    public function handle(): int
    {
        $iin = (string) $this->argument('iin');

        if (preg_match('/^\d{12}$/', $iin) !== 1) {
            $this->error('IIN must contain exactly 12 digits.');

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?: Str::password(16));
        $name = (string) ($this->option('name') ?: __('messages.common.administrator'));

        /** @var User $user */
        $user = User::query()->firstOrNew(['iin' => $iin]);
        $user->fill([
            'name' => $name,
            'first_name' => $name,
            'password' => Hash::make($password),
        ]);
        // `status`, `auth_provider` and `must_change_password` are system
        // fields and intentionally not mass assignable; without forceFill the
        // database default left the first administrator `pending`.
        $user->forceFill([
            'status' => UserStatus::Active,
            'must_change_password' => true,
            'auth_provider' => 'local',
        ])->save();

        $user->syncRoles(['admin']);

        $this->info('Administrator created or updated.');
        $this->line('IIN: '.$iin);
        $this->line('Temporary password: '.$password);
        $this->warn('The password is shown only once. Change it on first login.');

        return self::SUCCESS;
    }
}
