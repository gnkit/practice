<?php

declare(strict_types=1);

namespace App\Services\Grades;

use App\Enums\DiaryReviewerKind;
use App\Enums\UserStatus;
use App\Exceptions\MailUnavailableException;
use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\AccountInvitationService;
use App\Support\Rbac\RoleCompatibility;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReviewerInviteService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AccountInvitationService $invitations,
        private readonly Gate $gate,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{reviewer: DiaryReviewer, delivery: string|null}
     */
    public function inviteByIin(Diary $diary, array $data, User $actor): array
    {
        /** @var string $iin */
        $iin = $data['iin'];

        if ($iin === $diary->assignment->student?->iin) {
            throw ValidationException::withMessages([
                'iin' => __('messages.grades.self_invite'),
            ]);
        }

        /** @var User|null $existing */
        $existing = User::query()->where('iin', $iin)->first();

        if ($existing !== null) {
            return [
                'reviewer' => $this->attachExisting($diary, $existing, $actor),
                'delivery' => null,
            ];
        }

        $validator = Validator::make($data, [
            'role' => ['required', Rule::in(['external_reviewer'])],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'last_name' => ['required', 'string', 'max:255'],
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        // A student must never learn the shared initial password, so creating
        // a new reviewer is impossible while email invitations are disabled.
        if (! (bool) config('auth.mail_invites_enabled')) {
            throw new MailUnavailableException;
        }

        /** @var string $email */
        $email = $data['email'];

        if ($email === $actor->email) {
            throw ValidationException::withMessages([
                'email' => __('messages.grades.own_email'),
            ]);
        }

        /** @var array{reviewer: DiaryReviewer, user: User} $created */
        $created = DB::transaction(function () use ($diary, $data, $actor, $iin, $email): array {
            /** @var Diary $locked */
            $locked = Diary::query()->whereKey($diary->getKey())->lockForUpdate()->firstOrFail();
            $this->gate->forUser($actor)->authorize('inviteReviewer', $locked);
            $this->assertInvitable($locked);

            /** @var User $user */
            $user = User::query()->create([
                'iin' => $iin,
                'name' => trim(implode(' ', array_filter([
                    $data['last_name'] ?? null,
                    $data['first_name'] ?? null,
                    $data['middle_name'] ?? null,
                ]))),
                'last_name' => $data['last_name'],
                'first_name' => $data['first_name'],
                'middle_name' => $data['middle_name'] ?? null,
                'email' => $email,
            ]);
            $user->forceFill([
                'status' => UserStatus::Pending,
                'auth_provider' => 'local',
                'must_change_password' => false,
            ])->save();

            /** @var string $role */
            $role = $data['role'];
            $user->syncRoles([$role]);

            $this->audit->log($actor, 'user.created', $user, [], [
                'role' => $role,
                'iin' => $iin,
                'source' => 'student_reviewer_invite',
            ]);

            /** @var DiaryReviewer $reviewer */
            $reviewer = $locked->reviewers()->create([
                'user_id' => $user->id,
            ]);

            $this->audit->log($actor, 'reviewer.added_by_student', $reviewer, [], [
                'diary_id' => $locked->id,
                'user_id' => $user->id,
                'role' => DiaryReviewerKind::External->value,
            ]);

            return [
                'reviewer' => $reviewer,
                'user' => $user,
            ];
        });

        try {
            // SMTP runs after the user/reviewer transaction commits.
            $issued = $this->invitations->issue($created['user'], $actor);
        } catch (\Throwable $exception) {
            DB::transaction(static function () use ($created): void {
                $created['reviewer']->delete();
                $created['user']->syncRoles([]);
                $created['user']->delete();
            });

            throw $exception;
        }

        return [
            'reviewer' => $created['reviewer']->load('user'),
            'delivery' => $issued['delivery'],
        ];
    }

    private function attachExisting(Diary $diary, User $user, User $actor): DiaryReviewer
    {
        if (! RoleCompatibility::isPureExternal($user)) {
            throw ValidationException::withMessages([
                'iin' => __('messages.grades.external_role_invalid'),
            ]);
        }

        /** @var DiaryReviewer $reviewer */
        $reviewer = DB::transaction(function () use ($diary, $user, $actor): DiaryReviewer {
            /** @var Diary $locked */
            $locked = Diary::query()->whereKey($diary->getKey())->lockForUpdate()->firstOrFail();
            $this->gate->forUser($actor)->authorize('inviteReviewer', $locked);
            $this->assertInvitable($locked, $user->id);

            // Re-check under the transaction: a concurrent role change or
            // block must not turn a non-pure account into a reviewer.
            $fresh = User::query()->with('roles')->find($user->id);

            if ($fresh === null || ! RoleCompatibility::isPureExternal($fresh)) {
                throw ValidationException::withMessages([
                    'iin' => __('messages.grades.external_role_invalid'),
                ]);
            }

            /** @var DiaryReviewer $reviewer */
            $reviewer = $locked->reviewers()->create([
                'user_id' => $fresh->id,
            ]);

            $this->audit->log($actor, 'reviewer.added_by_student', $reviewer, [], [
                'diary_id' => $locked->id,
                'user_id' => $fresh->id,
                'role' => DiaryReviewerKind::External->value,
            ]);

            return $reviewer;
        });

        return $reviewer->load('user');
    }

    private function assertInvitable(Diary $diary, ?int $userId = null): void
    {
        if ($diary->final_grade !== null) {
            throw ValidationException::withMessages([
                'diary' => __('messages.grades.published_locked'),
            ]);
        }

        if ($userId !== null && $diary->reviewers()->where('user_id', $userId)->exists()) {
            throw ValidationException::withMessages([
                'iin' => __('messages.grades.reviewer_duplicate'),
            ]);
        }
    }
}
