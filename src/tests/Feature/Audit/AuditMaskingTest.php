<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Models\Assignment;
use App\Models\AuditLog;
use App\Models\Diary;
use App\Models\Institution;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Diaries\DiaryService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class AuditMaskingTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Mail::fake();
    }

    public function test_audit_logger_masks_iin_keys_recursively_and_keeps_other_fields(): void
    {
        app(AuditLogger::class)->record(
            null,
            'test.masked',
            null,
            null,
            [
                'iin' => '990101300123',
                'comment' => 'ИИН 990101300123 в комментарии',
            ],
            [
                'profile' => [
                    'iin' => '880101300123',
                ],
                'items' => [
                    ['iin' => '123456789012'],
                ],
                'report_path' => 'diaries/1/week-1.pdf',
                'comment' => 'Полный ИИН 990101300123 остаётся в тексте',
            ],
        );

        /** @var AuditLog $log */
        $log = AuditLog::query()->where('action', 'test.masked')->firstOrFail();

        $this->assertSame('********0123', $log->before['iin']);
        $this->assertSame('ИИН 990101300123 в комментарии', $log->before['comment']);
        $this->assertSame('********0123', $log->after['profile']['iin']);
        $this->assertSame('********9012', $log->after['items'][0]['iin']);
        $this->assertSame('diaries/1/week-1.pdf', $log->after['report_path']);
        $this->assertSame('Полный ИИН 990101300123 остаётся в тексте', $log->after['comment']);
    }

    public function test_user_created_audit_masks_the_iin(): void
    {
        $this->actingAs($this->userWithRole('admin'))
            ->postJson('/api/v1/users', [
                'iin' => '990101300123',
                'last_name' => 'Иванов',
                'first_name' => 'Иван',
                'roles' => ['student'],
            ])
            ->assertCreated();

        /** @var AuditLog $log */
        $log = AuditLog::query()->where('action', 'user.created')->latest('id')->firstOrFail();

        $this->assertSame('********0123', $log->after['iin']);
    }

    public function test_failed_login_audit_masks_the_iin(): void
    {
        $user = $this->userWithRole('student');
        $user->forceFill([
            'iin' => '990101300124',
            'password' => bcrypt('secret-password'),
        ])->save();

        $this->postJson('/api/v1/auth/login', [
            'iin' => '990101300124',
            'password' => 'wrong-password',
        ])->assertStatus(422);

        /** @var AuditLog $log */
        $log = AuditLog::query()->where('action', 'auth.login_failed')->latest('id')->firstOrFail();

        $this->assertSame('********0124', $log->after['iin']);
    }

    public function test_reviewer_invite_audit_masks_the_iin(): void
    {
        $admin = $this->userWithRole('admin');
        $student = $this->userWithRole('student');
        $tutor = $this->userWithRole('teacher');
        $institution = Institution::factory()->create();

        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $institution->id,
            'tutor_id' => $tutor->id,
        ]);

        /** @var Diary $diary */
        $diary = app(DiaryService::class)->createForAssignment(
            $assignment,
            CarbonImmutable::today()->subDays(3)->toDateString(),
            CarbonImmutable::today()->addDays(3)->toDateString(),
            $admin,
        );

        $this->actingAs($student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => '880202300123',
                'role' => 'external_reviewer',
                'email' => 'external@example.com',
                'last_name' => 'Сидоров',
                'first_name' => 'Пётр',
            ])
            ->assertCreated();

        /** @var User $external */
        $external = User::query()->where('iin', '880202300123')->firstOrFail();

        /** @var AuditLog $log */
        $log = AuditLog::query()
            ->where('action', 'user.created')
            ->where('entity_id', $external->id)
            ->firstOrFail();

        $this->assertSame('********0123', $log->after['iin']);
        $this->assertSame('student_reviewer_invite', $log->after['source']);
    }
}
