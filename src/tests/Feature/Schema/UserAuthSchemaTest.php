<?php

declare(strict_types=1);

namespace Tests\Feature\Schema;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserAuthSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_carry_password_change_and_login_timestamps(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'password_changed_at'));
        $this->assertTrue(Schema::hasColumn('users', 'last_login_at'));

        $indexes = collect(Schema::getIndexes('users'))->pluck('columns');

        $this->assertTrue($indexes->contains(['password_changed_at']));
        $this->assertTrue($indexes->contains(['last_login_at']));
    }

    public function test_invitation_token_hash_is_unique(): void
    {
        $index = collect(Schema::getIndexes('user_invitations'))
            ->first(static fn (array $index): bool => $index['columns'] === ['token_hash']);

        $this->assertNotNull($index, 'user_invitations.token_hash has no index.');
        $this->assertTrue($index['unique']);
    }

    public function test_duplicate_token_hash_is_rejected_by_the_database(): void
    {
        $user = User::factory()->create();

        DB::table('user_invitations')->insert([
            'user_id' => $user->id,
            'purpose' => 'activation',
            'token_hash' => str_repeat('a', 64),
            'expires_at' => now()->addDay(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('user_invitations')->insert([
            'user_id' => $user->id,
            'purpose' => 'activation',
            'token_hash' => str_repeat('a', 64),
            'expires_at' => now()->addDay(),
        ]);
    }
}
