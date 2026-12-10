<?php

declare(strict_types=1);

namespace Tests\Feature\Concurrency;

use App\Models\Assignment;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use PDO;
use PDOException;
use Tests\TestCase;

final class RowLockTest extends TestCase
{
    use DatabaseMigrations;

    public function test_a_second_connection_waits_on_a_locked_assignment_row(): void
    {
        $assignment = Assignment::factory()->create();

        $config = config('database.connections.mysql');
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $config['host'],
            $config['port'],
            $config['database'],
        );
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];

        $first = new PDO($dsn, $config['username'], $config['password'], $options);
        $second = new PDO($dsn, $config['username'], $config['password'], $options);
        $second->exec('set session innodb_lock_wait_timeout = 1');

        $first->beginTransaction();
        $lock = $first->prepare('select id from assignments where id = ? for update');
        $lock->execute([$assignment->id]);
        $this->assertSame($assignment->id, (int) $lock->fetchColumn());

        try {
            $second->beginTransaction();
            $contender = $second->prepare('select id from assignments where id = ? for update');
            $contender->execute([$assignment->id]);
            $this->fail('The second connection should not acquire the same row lock.');
        } catch (PDOException $exception) {
            $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
        } finally {
            $second->rollBack();
            $first->rollBack();
        }
    }

    public function test_conditional_token_consumption_is_single_use_across_connections(): void
    {
        $user = User::factory()->create();
        $invitation = UserInvitation::query()->create([
            'user_id' => $user->id,
            'purpose' => UserInvitation::PURPOSE_ACTIVATION,
            'token_hash' => hash('sha256', '123456'),
            'expires_at' => now()->addDay(),
        ]);

        $config = config('database.connections.mysql');
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $config['host'],
            $config['port'],
            $config['database'],
        );
        $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];

        $first = new PDO($dsn, $config['username'], $config['password'], $options);
        $second = new PDO($dsn, $config['username'], $config['password'], $options);

        $sql = 'update user_invitations set used_at = now() where id = ? and used_at is null';

        $first->beginTransaction();
        $consume = $first->prepare($sql);
        $consume->execute([$invitation->id]);
        $this->assertSame(1, $consume->rowCount());
        $first->commit();

        $second->beginTransaction();
        $replay = $second->prepare($sql);
        $replay->execute([$invitation->id]);
        $this->assertSame(0, $replay->rowCount());
        $second->commit();
    }
}
