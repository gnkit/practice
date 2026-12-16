<?php

declare(strict_types=1);

namespace Tests\Feature\Diary;

use App\Enums\UserStatus;
use App\Mail\SetPasswordMail;
use App\Models\Assignment;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\Institution;
use App\Models\User;
use App\Services\Diaries\DiaryService;
use App\Services\Grades\ReviewerInviteService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

class ReviewerInviteTest extends TestCase
{
    use CreatesUsers;
    use RefreshDatabase;

    private User $admin;

    private User $tutor;

    private User $student;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);

        Mail::fake();

        $this->admin = $this->userWithRole('admin');
        $this->tutor = $this->userWithRole('teacher');
        $this->student = $this->userWithRole('student');
        $this->institution = Institution::factory()->create();
    }

    private function diaryFor(User $student): Diary
    {
        $assignment = Assignment::factory()->create([
            'student_id' => $student->id,
            'institution_id' => $this->institution->id,
            'tutor_id' => $this->tutor->id,
        ]);

        return app(DiaryService::class)->createForAssignment(
            $assignment,
            CarbonImmutable::today()->subDays(3)->toDateString(),
            CarbonImmutable::today()->addDays(3)->toDateString(),
            $this->admin,
        );
    }

    public function test_student_invites_an_existing_external_reviewer_by_iin(): void
    {
        $diary = $this->diaryFor($this->student);
        $external = $this->userWithRole('external_reviewer');
        $external->forceFill(['iin' => '880101300123'])->save();

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => '880101300123',
            ])
            ->assertCreated()
            ->assertJsonPath('data.user.id', $external->id)
            ->assertJsonPath('meta.delivery', null);

        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $external->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'reviewer.added_by_student']);
    }

    public function test_student_creates_a_new_external_reviewer_with_an_email_link(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => '880202300123',
                'role' => 'external_reviewer',
                'email' => 'external@example.com',
                'last_name' => 'Сидоров',
                'first_name' => 'Пётр',
            ])
            ->assertCreated()
            ->assertJsonPath('data.user.full_name', 'Сидоров Пётр')
            ->assertJsonPath('meta.delivery', 'email');

        /** @var User $external */
        $external = User::query()->where('iin', '880202300123')->firstOrFail();

        $this->assertSame(UserStatus::Pending, $external->status);
        $this->assertTrue($external->hasRole('external_reviewer'));
        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $external->id,
        ]);

        $url = '';

        Mail::assertSent(SetPasswordMail::class, function (SetPasswordMail $mail) use (&$url): bool {
            $url = $mail->url;

            return $mail->hasTo('external@example.com');
        });

        $token = (string) parse_url($url, PHP_URL_FRAGMENT);

        $this->postJson('/api/v1/auth/set-password', [
            'token' => $token,
            'password' => 'External-Practice-2026',
            'password_confirmation' => 'External-Practice-2026',
        ])
            ->assertOk()
            ->assertJsonPath('data.user.status', 'active');

        $this->assertSame(UserStatus::Active, $external->refresh()->status);
    }

    public function test_student_cannot_create_a_reviewer_while_mail_is_disabled(): void
    {
        config(['auth.mail_invites_enabled' => false]);

        $diary = $this->diaryFor($this->student);

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => '880303300123',
                'role' => 'external_reviewer',
                'email' => 'external@example.com',
                'last_name' => 'Сидоров',
                'first_name' => 'Пётр',
            ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'mail_unavailable');

        $this->assertDatabaseMissing('users', ['iin' => '880303300123']);
        Mail::assertNothingSent();
    }

    public function test_students_do_not_receive_reviewer_iin(): void
    {
        $diary = $this->diaryFor($this->student);

        $studentResponse = $this->actingAs($this->student)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.assignment.student.iin', $this->student->iin)
            ->assertJsonPath('data.assignment.tutor.iin', null);

        $studentResponse->assertJsonPath('data.reviewers.0.user.full_name', $this->tutor->full_name);
        $this->assertArrayNotHasKey(
            'iin',
            $studentResponse->json('data.reviewers.0.user') ?? [],
        );

        $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.assignment.tutor.iin', $this->tutor->iin)
            ->assertJsonPath('data.reviewers.0.user.iin', $this->tutor->iin);
    }

    public function test_external_reviewer_sees_only_own_reviewer_iin_and_student_iin(): void
    {
        $diary = $this->diaryFor($this->student);
        $own = $this->userWithRole('external_reviewer', ['iin' => '880111300123']);
        $other = $this->userWithRole('external_reviewer', ['iin' => '880222300123']);
        DiaryReviewer::factory()->create(['diary_id' => $diary->id, 'user_id' => $own->id]);
        DiaryReviewer::factory()->create(['diary_id' => $diary->id, 'user_id' => $other->id]);

        $response = $this->actingAs($own)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.assignment.student.iin', $this->student->iin)
            ->assertJsonPath('data.assignment.tutor.iin', null);

        $reviewers = collect($response->json('data.reviewers'))->keyBy('user.id');

        $this->assertSame($own->iin, $reviewers[$own->id]['user']['iin']);
        $this->assertArrayNotHasKey('iin', $reviewers[$other->id]['user']);
        $this->assertArrayNotHasKey('iin', $reviewers[$this->tutor->id]['user']);
    }

    public function test_staff_with_view_permission_sees_full_iin_payload(): void
    {
        $diary = $this->diaryFor($this->student);
        $external = $this->userWithRole('external_reviewer', ['iin' => '880333300123']);
        DiaryReviewer::factory()->create(['diary_id' => $diary->id, 'user_id' => $external->id]);

        $response = $this->actingAs($this->admin)
            ->getJson("/api/v1/diaries/{$diary->id}")
            ->assertOk()
            ->assertJsonPath('data.assignment.student.iin', $this->student->iin)
            ->assertJsonPath('data.assignment.tutor.iin', $this->tutor->iin);

        $reviewers = collect($response->json('data.reviewers'))->keyBy('user.id');
        $this->assertSame($external->iin, $reviewers[$external->id]['user']['iin']);
    }

    public function test_existing_external_reviewer_can_still_be_added_when_mail_is_disabled(): void
    {
        config(['auth.mail_invites_enabled' => false]);
        $diary = $this->diaryFor($this->student);
        $external = $this->userWithRole('external_reviewer', ['iin' => '880444300123']);

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => $external->iin,
            ])
            ->assertCreated()
            ->assertJsonPath('data.user.id', $external->id)
            ->assertJsonPath('meta.delivery', null);

        $this->assertDatabaseHas('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $external->id,
        ]);
        Mail::assertNothingSent();
    }

    public function test_student_cannot_invite_themselves(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => $this->student->iin,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('iin');
    }

    public function test_student_cannot_invite_a_staff_user(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => $this->admin->iin,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('iin');
    }

    public function test_new_user_requires_email_and_role(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => '880303300123',
                'last_name' => 'Без',
                'first_name' => 'Почты',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'role']);
    }

    public function test_email_must_not_repeat_the_student_email(): void
    {
        $diary = $this->diaryFor($this->student);

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => '880404300123',
                'role' => 'external_reviewer',
                'email' => $this->student->email,
                'last_name' => 'Свой',
                'first_name' => 'Адрес',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_duplicate_reviewer_is_rejected(): void
    {
        $diary = $this->diaryFor($this->student);
        $external = $this->userWithRole('external_reviewer');
        $external->forceFill(['iin' => '880505300123'])->save();

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", ['iin' => '880505300123'])
            ->assertCreated();

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", ['iin' => '880505300123'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('iin');
    }

    public function test_another_student_cannot_invite(): void
    {
        $diary = $this->diaryFor($this->student);
        $stranger = $this->userWithRole('student');
        $stranger->forceFill(['iin' => '880606300123'])->save();

        $this->actingAs($stranger)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", ['iin' => '880101300123'])
            ->assertForbidden();
    }

    public function test_service_reauthorizes_invite_under_diary_lock(): void
    {
        $diary = $this->diaryFor($this->student);
        $external = $this->userWithRole('external_reviewer');
        $external->forceFill(['iin' => '880101300123'])->save();

        $this->revokeRolePermission($this->student, 'diaries.view');

        try {
            app(ReviewerInviteService::class)->inviteByIin(
                $diary,
                ['iin' => '880101300123'],
                $this->student,
            );
            $this->fail('Ожидалось, что invite перепроверит diaries.view под lock.');
        } catch (AuthorizationException) {
            // Expected: invite re-authorises on the locked diary.
        }

        $this->assertDatabaseMissing('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $external->id,
        ]);
    }

    public function test_lookup_reports_existing_and_missing_users(): void
    {
        $diary = $this->diaryFor($this->student);
        $external = $this->userWithRole('external_reviewer');
        $external->forceFill(['iin' => '880707300123'])->save();

        $this->actingAs($this->student)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-lookup?iin=880707300123")
            ->assertOk()
            ->assertJsonPath('data.found', true)
            ->assertJsonPath('data.can_add', true)
            ->assertJsonPath('data.user.id', $external->id);

        $this->actingAs($this->student)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-lookup?iin=880808300123")
            ->assertOk()
            ->assertJsonPath('data.found', false);
    }

    public function test_lookup_does_not_disclose_a_non_reviewer_name(): void
    {
        $diary = $this->diaryFor($this->student);
        $staff = $this->userWithRole('dean', ['iin' => '880404300123']);

        $this->actingAs($this->student)
            ->getJson("/api/v1/diaries/{$diary->id}/reviewer-lookup?iin={$staff->iin}")
            ->assertOk()
            ->assertJsonPath('data.found', true)
            ->assertJsonPath('data.can_add', false)
            ->assertJsonMissingPath('data.user');
    }

    public function test_staff_with_external_role_cannot_be_invited(): void
    {
        $diary = $this->diaryFor($this->student);
        $mixed = $this->userWithRole('dean', ['iin' => '880505300123']);
        $mixed->assignRole('external_reviewer');

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => $mixed->iin,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('iin');

        $this->assertDatabaseMissing('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $mixed->id,
        ]);
    }

    public function test_pending_external_reviewer_cannot_be_invited(): void
    {
        $diary = $this->diaryFor($this->student);
        $pending = User::factory()->pending()->create(['iin' => '880606300123']);
        $pending->assignRole('external_reviewer');

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => $pending->iin,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('iin');

        $this->assertDatabaseMissing('diary_reviewers', [
            'diary_id' => $diary->id,
            'user_id' => $pending->id,
        ]);
    }

    public function test_invite_is_blocked_after_publication(): void
    {
        $diary = $this->diaryFor($this->student);
        $diary->update(['final_grade' => 90]);

        $this->actingAs($this->student)
            ->postJson("/api/v1/diaries/{$diary->id}/reviewers/by-iin", [
                'iin' => '880909300123',
            ])
            ->assertForbidden();
    }
}
