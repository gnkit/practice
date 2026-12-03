<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use App\Models\DiaryWeekSchoolConfirmation;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DiarySchoolConfirmationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Gate $gate,
    ) {}

    public function update(DiaryWeek $week, ?string $comment, User $actor): DiaryWeek
    {
        $this->gate->authorize('manageSchoolConfirmation', $week);

        if (! in_array($week->status, [DiaryWeekStatus::Submitted, DiaryWeekStatus::Checked], true)) {
            throw ValidationException::withMessages([
                'week' => __('messages.weeks.confirm_school_state'),
            ]);
        }

        DB::transaction(function () use ($week, $comment, $actor): void {
            $existing = $week->schoolConfirmations()
                ->where('user_id', $actor->id)
                ->first();

            /** @var DiaryWeekSchoolConfirmation $confirmation */
            $confirmation = $week->schoolConfirmations()->updateOrCreate(
                ['user_id' => $actor->id],
                ['comment' => $comment],
            );

            $this->audit->log(
                $actor,
                'week.school_confirmed',
                $week,
                $existing === null ? [] : ['comment' => $existing->comment],
                [
                    'confirmation_id' => $confirmation->id,
                    'user_id' => $actor->id,
                    'comment' => $comment,
                ],
            );
        });

        return $week->refresh()->load(['diary', 'schoolConfirmations.user']);
    }

    public function remove(DiaryWeek $week, User $actor): DiaryWeek
    {
        $this->gate->authorize('manageSchoolConfirmation', $week);

        DB::transaction(function () use ($week, $actor): void {
            /** @var DiaryWeekSchoolConfirmation $confirmation */
            $confirmation = $week->schoolConfirmations()
                ->where('user_id', $actor->id)
                ->firstOrFail();

            $this->audit->log($actor, 'week.school_confirmation_removed', $week, [
                'confirmation_id' => $confirmation->id,
                'user_id' => $actor->id,
                'comment' => $confirmation->comment,
            ]);

            $confirmation->delete();
        });

        return $week->refresh()->load(['diary', 'schoolConfirmations.user']);
    }
}
