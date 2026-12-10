<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CreateAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_creates_an_admin_with_a_localized_default_name(): void
    {
        $this->seed(RoleSeeder::class);

        $this->artisan('practice:create-admin', [
            'iin' => '990101300999',
            '--password' => 'AdminStrongPass123',
        ])->assertSuccessful();

        $admin = User::query()->where('iin', '990101300999')->firstOrFail();

        $this->assertSame(__('messages.common.administrator'), $admin->name);
        $this->assertSame(__('messages.common.administrator'), $admin->first_name);
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertSame(UserStatus::Active, $admin->status);
        $this->assertTrue($admin->must_change_password);
    }

    public function test_command_rejects_a_short_iin(): void
    {
        $this->artisan('practice:create-admin', [
            'iin' => '123',
            '--password' => 'AdminStrongPass123',
        ])->assertFailed();
    }
}
