<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Mail\SetPasswordMail;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class SetPasswordTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Mail::fake();
    }

    public function test_password_email_keeps_the_token_in_the_fragment(): void
    {
        $student = User::factory()->pending()->create(['email' => 'student@example.com']);
        $student->assignRole('student');

        $this->actingAs($this->userWithRole('admin'))
            ->postJson("/api/v1/users/{$student->id}/invitations")
            ->assertCreated()
            ->assertJsonPath('data.delivery', 'email');

        $url = '';

        Mail::assertSent(SetPasswordMail::class, function (SetPasswordMail $mail) use (&$url): bool {
            $url = $mail->url;

            return true;
        });

        $parts = parse_url($url);

        $this->assertSame('/set-password', $parts['path'] ?? null);
        $this->assertArrayNotHasKey('query', $parts);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{64}$/', (string) ($parts['fragment'] ?? ''));
    }
}
