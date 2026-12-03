<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use App\Models\DiaryWeekSchoolConfirmation;
use App\Models\User;
use App\Services\Diaries\SubmissionWindow;
use App\Services\Diaries\WeekGenerator;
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
        $diary = $week->diary;

        [$startsOn, $endsOn] = WeekGenerator::boundsFor(
            $diary->starts_on->toDateString(),
            $diary->ends_on->toDateString(),
            $week->number,
        );

        $isOverdue = $week->status === DiaryWeekStatus::Draft
            && CarbonImmutable::today()->gt(SubmissionWindow::deadline($week));

        /** @var User|null $user */
        $user = $request->user();

        return [
            'id' => $week->id,
            'number' => $week->number,
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn->toDateString(),
            'status' => $week->status->value,
            'student_comment' => $week->student_comment,
            'reviewer_comment' => $week->reviewer_comment,
            'is_overdue' => $isOverdue,
            'is_open_for_submission' => SubmissionWindow::isOpen($week),
            'submission_state' => SubmissionWindow::state($week),
            'can_review' => $user?->can('uploadExplanation', $week) ?? false,
            'can_return' => $user?->can('returnWeek', $week) ?? false,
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
            'report' => $this->file($week, $week->report_path, 'report'),
            'explanation' => $this->file($week, $week->explanation_path, 'explanation'),
        ];
    }

    /**
     * @return array{download_url: string, file_name: string}|null
     */
    private function file(DiaryWeek $week, ?string $path, string $type): ?array
    {
        if ($path === null) {
            return null;
        }

        return [
            'download_url' => '/api/v1/diary-weeks/'.$week->id.'/'.$type.'/download',
            'file_name' => $type.'.'.pathinfo($path, PATHINFO_EXTENSION),
        ];
    }
}
