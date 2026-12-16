<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Models\User;
use App\Services\Grades\FinalGradeService;
use App\Support\DataScope;
use App\Support\DiaryActivity;
use App\Support\DiaryStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Diary */
class DiaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Diary $diary */
        $diary = $this->resource;

        /** @var User|null $user */
        $user = $request->user();

        $canManageReviewers = $user?->can('manageReviewers', $diary) ?? false;
        $canCorrectReviewers = $user?->can('correctReviewersAfterPublication', $diary) ?? false;
        $canSeePendingReviewers = $user !== null
            && ($user->can('diaries.manage') || $user->can('diaries.regrade'));
        $publishBlockers = $canManageReviewers ? FinalGradeService::blockersFor($diary) : [];

        $diary->loadMissing(['weeks', 'reviewers', 'assignment.tutor']);

        // Give the policy the diary already loaded for this row instead of
        // letting AssignmentPolicy::changeTutor() query it once per diary.
        if ($diary->relationLoaded('assignment') && $diary->assignment !== null) {
            $diary->assignment->setRelation('diary', $diary);
        }

        $pendingReviewersCount = $diary->reviewers
            ->filter(fn ($reviewer): bool => $reviewer->grade === null)
            ->count();

        $allWeeksChecked = $diary->weeks->isNotEmpty()
            && $diary->weeks->every(
                fn ($week): bool => $week->status === DiaryWeekStatus::Checked,
            );

        $periodLocked = DiaryActivity::hasActivity($diary);
        $canUpdate = $user?->can('update', $diary) ?? false;
        $seesFullIin = $user !== null && (
            $user->can('diaries.manage')
            || $user->can('diaries.regrade')
            || $user->can('orders.view')
        );
        $canBoundaryAfterActivity = $user !== null
            && (DataScope::isGlobalAdmin($user)
                || ($user->can('diaries.manage')
                    && $user->can('diaries.manage_past_submission')));
        $canUpdateDates = $canUpdate && (! $periodLocked || $canBoundaryAfterActivity);

        return [
            'id' => $diary->id,
            'starts_on' => $diary->starts_on->toDateString(),
            'ends_on' => $diary->ends_on->toDateString(),
            'final_grade' => $diary->final_grade,
            'final_grade_pending' => FinalGradeService::isPending($diary),
            'pending_reviewers' => $canSeePendingReviewers ? $this->pendingReviewers($diary) : [],
            'pending_reviewers_count' => $pendingReviewersCount,
            'status' => DiaryStatus::for($diary),
            'assignment' => $this->whenLoaded('assignment', fn (): array => [
                'id' => $diary->assignment->id,
                'order' => [
                    'id' => $diary->assignment->order->id,
                    'number' => $diary->assignment->order->number,
                ],
                'student' => [
                    'id' => $diary->assignment->student->id,
                    'full_name' => $diary->assignment->student->full_name,
                    'iin' => $diary->assignment->student->iin,
                ],
                'institution' => [
                    'id' => $diary->assignment->institution->id,
                    'name' => $diary->assignment->institution->name,
                ],
                'tutor' => $diary->assignment->tutor === null ? null : [
                    'id' => $diary->assignment->tutor->id,
                    'full_name' => $diary->assignment->tutor->full_name,
                    'iin' => $seesFullIin ? $diary->assignment->tutor->iin : null,
                ],
            ]),
            'weeks' => $this->weeks($diary),
            'reviewers' => $this->reviewers($diary),
            'school_characteristic_file' => $this->schoolCharacteristicFile($diary),
            'can_manage_school_characteristic' => $user?->can('manageSchoolCharacteristic', $diary) ?? false,
            'all_weeks_checked' => $allWeeksChecked,
            'is_period_locked' => $periodLocked,
            'can_manage' => $canUpdate,
            'can_update_dates' => $canUpdateDates,
            'can_extend_submission' => $user?->can('extendSubmission', $diary) ?? false,
            'can_correct_period' => $diary->final_grade === null
                && ($user?->can('correctPeriod', $diary) ?? false),
            'can_manage_reviewers' => $canManageReviewers,
            'can_correct_reviewers' => $canCorrectReviewers,
            'can_change_tutor' => $user?->can('changeTutor', $diary->assignment) ?? false,
            'can_invite_reviewer' => $user?->can('inviteReviewer', $diary) ?? false,
            'can_publish' => $canManageReviewers
                && $diary->final_grade === null
                && $publishBlockers === [],
            'publish_blockers' => $publishBlockers,
            'created_at' => $diary->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array{id: int, user: array{id: int, full_name: string}}>
     */
    private function pendingReviewers(Diary $diary): array
    {
        $pending = [];

        foreach ($diary->reviewers as $reviewer) {
            if ($reviewer->grade !== null) {
                continue;
            }

            $pending[] = [
                'id' => $reviewer->id,
                'user' => [
                    'id' => $reviewer->user_id,
                    'full_name' => $reviewer->user->full_name,
                ],
            ];
        }

        return $pending;
    }

    /**
     * @return array{download_url: string, file_name: string}|null
     */
    private function schoolCharacteristicFile(Diary $diary): ?array
    {
        $path = $diary->school_characteristic_path;

        if ($path === null) {
            return null;
        }

        return [
            'download_url' => '/api/v1/diaries/'.$diary->id.'/school-characteristic/file',
            'file_name' => 'characteristic.'.pathinfo($path, PATHINFO_EXTENSION),
        ];
    }

    /**
     * @return list<array<string, mixed>>|mixed
     */
    private function reviewers(Diary $diary): mixed
    {
        return $this->whenLoaded('reviewers', function () use ($diary): array {
            $diary->reviewers->each->setRelation('diary', $diary);

            return DiaryReviewerResource::collection($diary->reviewers)->resolve();
        });
    }

    /**
     * @return list<array<string, mixed>>|mixed
     */
    private function weeks(Diary $diary): mixed
    {
        return $this->whenLoaded('weeks', function () use ($diary): array {
            $diary->weeks->each->setRelation('diary', $diary);

            return DiaryWeekResource::collection($diary->weeks)->resolve();
        });
    }
}
