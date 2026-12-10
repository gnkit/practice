<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RequestIdTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_id_is_returned_and_written_to_the_audit_log(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret-password')]);

        $this->withHeader('X-Request-Id', 'req-abc-1234')
            ->postJson('/api/v1/auth/login', [
                'iin' => $user->iin,
                'password' => 'wrong-password',
            ])
            ->assertStatus(422)
            ->assertHeader('X-Request-Id', 'req-abc-1234');

        /** @var AuditLog $log */
        $log = AuditLog::query()->where('action', 'auth.login_failed')->firstOrFail();

        $this->assertSame('req-abc-1234', $log->request_id);
    }

    public function test_invalid_request_id_is_replaced_with_a_uuid(): void
    {
        $response = $this->withHeader('X-Request-Id', 'not a valid id!')
            ->getJson('/api/v1/health')
            ->assertOk();

        $id = (string) $response->headers->get('X-Request-Id');

        $this->assertNotSame('not a valid id!', $id);
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/',
            $id,
        );
    }
}
