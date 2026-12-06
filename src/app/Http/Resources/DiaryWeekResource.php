<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use App\Models\DiaryWeekSchoolConfirmation;
use App\Models\User;
use App\Services\Diaries\SubmissionWindow;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DiaryWeek */
class DiaryWeekResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var DiaryWeek $week */
        $week = $this->resource;
        $week->loadMissing('schoolConfirmations.user');

        $isOverdue = $week->status === DiaryWeekStatus::Draft
            && CarbonImmutable::today()->gt(SubmissionWindow::deadline($week));

        /** @var User|null $user */
        $user = $request->user();
        $canReturn = $user?->can('returnWeek', $week) ?? false;
        $canOpen = $user?->can('openSubmission', $week) ?? false;

        return [
            'id' => $week->id,
            'number' => $week->number,
            'starts_on' => $week->starts_on->toDateString(),
            'ends_on' => $week->ends_on->toDateString(),
            'status' => $week->status->value,
            'student_comment' => $week->student_comment,
            'reviewer_comment' => $week->reviewer_comment,
            'is_overdue' => $isOverdue,
            'is_open_for_submission' => SubmissionWindow::isOpen($week),
            'submission_state' => SubmissionWindow::state($week),
            'can_review' => ($user?->can('check', $week) ?? false)
                || ($user?->can('returnWeek', $week) ?? false),
            'can_return' => $canReturn,
            'return_until_max' => $canReturn
                ? SubmissionWindow::returnMax($week)->toDateString()
                : null,
            'school_confirmations' => $week->schoolConfirmations
                ->map(fn (DiaryWeekSchoolConfirmation $confirmation): array => [
                    'id' => $confirmation->id,
                    'comment' => $confirmation->comment,
                    'user' => [
                        'id' => $confirmation->user->id,
                        'full_name' => $confirmation->user->full_name,
                    ],
                    'created_at' => $confirmation->created_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'school_confirmed' => $week->schoolConfirmed,
            'can_confirm_school' => $user?->can('confirmSchool', $week) ?? false,
            'can_remove_school_confirmation' => $user?->can('manageSchoolConfirmation', $week) ?? false,
            'submission_open_until' => $week->submission_open_until?->toDateString(),
            'submission_until_max' => $canOpen
                ? SubmissionWindow::maxOpenUntil()->toDateString()
                : null,
            'can_open_submission' => $canOpen,
            'can_close_submission' => $user?->can('closeSubmission', $week) ?? false,
            'report' => $this->file($week, $week->report_path),
        ];
    }

    /**
     * @return array{download_url: string, file_name: string}|null
     */
    private function file(DiaryWeek $week, ?string $path): ?array
    {
        if ($path === null) {
            return null;
        }

        return [
            'download_url' => '/api/v1/diary-weeks/'.$week->id.'/report/download',
            'file_name' => 'report.'.pathinfo($path, PATHINFO_EXTENSION),
        ];
    }
}
