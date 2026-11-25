<?php

declare(strict_types=1);

namespace App\Services\Grades;

use App\Models\Diary;
use App\Models\DiaryReviewer;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\AccountInvitationService;
use App\Support\DiaryReviewerRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReviewerInviteService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly AccountInvitationService $invitations,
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
                'iin' => 'Нельзя добавить себя в оценивающие.',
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
            'role' => ['required', Rule::in(['subject_teacher', 'class_teacher'])],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'last_name' => ['required', 'string', 'max:255'],
            'first_name' => ['required', 'string', 'max:255'],
            'middle_name' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var string $email */
        $email = $data['email'];

        if ($email === $actor->email) {
            throw ValidationException::withMessages([
                'email' => 'Нельзя использовать свою почту.',
            ]);
        }

        return DB::transaction(function () use ($diary, $data, $actor, $iin, $email): array {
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
                'status' => 'pending',
                'auth_provider' => 'local',
                'must_change_password' => false,
            ]);

            /** @var string $role */
            $role = $data['role'];
            $user->assignRole($role);

            $this->audit->log($actor, 'user.created', $user, [], [
                'role' => $role,
                'iin' => $iin,
                'source' => 'student_reviewer_invite',
            ]);

            /** @var DiaryReviewer $reviewer */
            $reviewer = $diary->reviewers()->create([
                'user_id' => $user->id,
            ]);

            $this->audit->log($actor, 'reviewer.added_by_student', $reviewer, [], [
                'diary_id' => $diary->id,
                'user_id' => $user->id,
                'role' => DiaryReviewerRoles::forUser($user),
            ]);

            $issued = $this->invitations->issue($user, $actor);

            return [
                'reviewer' => $reviewer->load('user'),
                'delivery' => $issued['delivery'],
            ];
        });
    }

    private function attachExisting(Diary $diary, User $user, User $actor): DiaryReviewer
    {
        if (! $user->hasAnyRole(['subject_teacher', 'class_teacher'])) {
            throw ValidationException::withMessages([
                'iin' => 'Пользователь не может быть внешним оценивающим.',
            ]);
        }

        if ($diary->reviewers()->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'iin' => 'Пользователь уже добавлен в оценивающие.',
            ]);
        }

        /** @var DiaryReviewer $reviewer */
        $reviewer = $diary->reviewers()->create([
            'user_id' => $user->id,
        ]);

        $this->audit->log($actor, 'reviewer.added_by_student', $reviewer, [], [
            'diary_id' => $diary->id,
            'user_id' => $user->id,
            'role' => DiaryReviewerRoles::forUser($user),
        ]);

        return $reviewer->load('user');
    }
}
