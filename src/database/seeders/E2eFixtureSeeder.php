<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Creates the stable E2E actors from the E2E_* environment variables.
 *
 * The seeder is idempotent: an existing fixture is reused, its password is
 * refreshed from the environment and its role is reset. Without the variables
 * it does nothing — there are deliberately no default passwords.
 */
final class E2eFixtureSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('E2eFixtureSeeder is allowed only in local/testing.');

            return;
        }

        $this->seedUser(
            iinVariable: 'E2E_IIN',
            passwordVariable: 'E2E_PASSWORD',
            role: 'admin',
            firstName: 'Администратор',
        );

        $this->seedUser(
            iinVariable: 'E2E_STUDENT_IIN',
            passwordVariable: 'E2E_STUDENT_PASSWORD',
            role: 'student',
            firstName: 'Студент',
        );

        $this->seedUser(
            iinVariable: 'E2E_MULTI_IIN',
            passwordVariable: 'E2E_MULTI_PASSWORD',
            role: ['teacher', 'department_head'],
            firstName: 'Сотрудник',
        );
    }

    /**
     * @param  string|list<string>  $role
     */
    private function seedUser(
        string $iinVariable,
        string $passwordVariable,
        string|array $role,
        string $firstName,
    ): void {
        $iin = $this->envString($iinVariable);
        $password = $this->envString($passwordVariable);

        if ($iin === '' || $password === '') {
            return;
        }

        $user = User::query()->firstOrCreate(
            ['iin' => $iin],
            [
                'name' => 'E2E '.$firstName,
                'last_name' => 'E2E',
                'first_name' => $firstName,
                'password' => $password,
                'status' => 'active',
                'auth_provider' => 'local',
                'must_change_password' => false,
            ],
        );

        // Keep a rerun deterministic even when the fixture already exists.
        if (! $user->wasRecentlyCreated) {
            $user->forceFill([
                'password' => $password,
                'status' => 'active',
                'auth_provider' => 'local',
                'must_change_password' => false,
            ])->save();
        }

        $user->syncRoles(is_array($role) ? $role : [$role]);
    }

    private function envString(string $key): string
    {
        $value = env($key);

        return is_string($value) ? trim($value) : '';
    }
}
