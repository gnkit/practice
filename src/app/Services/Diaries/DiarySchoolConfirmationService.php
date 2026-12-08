<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\DiaryWeekStatus;
use App\Models\DiaryWeek;
use App\Models\DiaryWeekSchoolConfirmation;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifications\PracticeNotificationService;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DiarySchoolConfirmationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Gate $gate,
        private readonly PracticeNotificationService $notifications,
    ) {}

    public function update(DiaryWeek $week, ?string $comment, User $actor): DiaryWeek
    {
        $this->gate->authorize('manageSchoolConfirmation', $week);

        if (! in_array($week->status, [DiaryWeekStatus::Submitted, DiaryWeekStatus::Checked], true)) {
            throw ValidationException::withMessages([
                'week' => __('messages.weeks.confirm_school_state'),
            ]);
        }

        if ($comment !== null && Str::length($comment) > 500) {
            throw ValidationException::withMessages([
                'comment' => __('messages.validation.comment.max'),
            ]);
        }

        $created = false;

        DB::transaction(function () use ($week, $comment, $actor, &$created): void {
            /** @var DiaryWeek $locked */
            $locked = DiaryWeek::query()
                ->whereKey($week->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $hadAny = $locked->schoolConfirmations()->exists();
            $existing = $locked->schoolConfirmations()
                ->where('user_id', $actor->id)
                ->first();

            /** @var DiaryWeekSchoolConfirmation $confirmation */
            $confirmation = $locked->schoolConfirmations()->updateOrCreate(
                ['user_id' => $actor->id],
                ['comment' => $comment],
            );

            // Only the first confirmation of the week notifies, not the first
            // confirmation of each representative.
            $created = ! $hadAny;

            $this->audit->log(
                $actor,
                'week.school_confirmed',
                $locked,
                $existing === null ? [] : ['comment' => $existing->comment],
                [
                    'confirmation_id' => $confirmation->id,
                    'user_id' => $actor->id,
                    'comment' => $comment,
                ],
            );
        });

        $updated = $week->refresh()->load(['diary', 'schoolConfirmations.user']);

        if ($created) {
            $this->notifications->schoolConfirmed($updated, $actor);
        }

        return $updated;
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
