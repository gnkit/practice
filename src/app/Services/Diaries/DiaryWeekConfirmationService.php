<?php

declare(strict_types=1);

namespace App\Services\Diaries;

use App\Enums\DiaryWeekStatus;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\DiaryWeekConfirmation;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifications\PracticeNotificationService;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class DiaryWeekConfirmationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Gate $gate,
        private readonly PracticeNotificationService $notifications,
    ) {}

    public function update(DiaryWeek $week, ?string $comment, User $actor): DiaryWeek
    {
        if ($comment !== null && Str::length($comment) > 500) {
            throw ValidationException::withMessages([
                'comment' => __('messages.validation.comment.max'),
            ]);
        }

        $created = false;

        DB::transaction(function () use ($week, $comment, $actor, &$created): void {
            /** @var Diary $diary */
            $diary = Diary::query()
                ->whereKey($week->diary_id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var DiaryWeek $locked */
            $locked = DiaryWeek::query()
                ->whereKey($week->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $locked->setRelation('diary', $diary);

            // Re-check publication, status and representative eligibility on
            // the locked rows, after the policy passed on the loaded model.
            $this->gate->forUser($actor)->authorize('manageWeekConfirmation', $locked);

            if (! in_array($locked->status, [DiaryWeekStatus::Submitted, DiaryWeekStatus::Checked], true)) {
                throw ValidationException::withMessages([
                    'week' => __('messages.weeks.confirm_week_state'),
                ]);
            }

            $hadAny = $locked->confirmations()->exists();
            $existing = $locked->confirmations()
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();
            $beforeComment = $existing?->comment;

            if ($existing !== null) {
                $existing->update(['comment' => $comment]);
                $confirmation = $existing;
            } else {
                /** @var DiaryWeekConfirmation $confirmation */
                $confirmation = $locked->confirmations()->create([
                    'user_id' => $actor->id,
                    'comment' => $comment,
                ]);
            }

            // Only the first confirmation of the week notifies, not the first
            // confirmation of each representative.
            $created = ! $hadAny;

            $this->audit->log(
                $actor,
                'week.confirmed',
                $locked,
                $existing === null ? [] : ['comment' => $beforeComment],
                [
                    'confirmation_id' => $confirmation->id,
                    'user_id' => $actor->id,
                    'comment' => $comment,
                ],
            );
        });

        $updated = $week->refresh()->load(['diary', 'confirmations.user']);

        if ($created) {
            $this->notifications->weekConfirmed($updated, $actor);
        }

        return $updated;
    }

    public function remove(DiaryWeek $week, User $actor): DiaryWeek
    {
        DB::transaction(function () use ($week, $actor): void {
            /** @var Diary $diary */
            $diary = Diary::query()
                ->whereKey($week->diary_id)
                ->lockForUpdate()
                ->firstOrFail();

            /** @var DiaryWeek $locked */
            $locked = DiaryWeek::query()
                ->whereKey($week->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $locked->setRelation('diary', $diary);

            $this->gate->forUser($actor)->authorize('manageWeekConfirmation', $locked);

            /** @var DiaryWeekConfirmation $confirmation */
            $confirmation = $locked->confirmations()
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->audit->log($actor, 'week.confirmation_removed', $locked, [
                'confirmation_id' => $confirmation->id,
                'user_id' => $actor->id,
                'comment' => $confirmation->comment,
            ]);

            $confirmation->delete();
        });

        return $week->refresh()->load(['diary', 'confirmations.user']);
    }
}
