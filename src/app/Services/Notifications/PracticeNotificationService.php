<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Jobs\SendNotificationOutboxJob;
use App\Models\Diary;
use App\Models\DiaryWeek;
use App\Models\NotificationOutbox;
use App\Models\Order;
use App\Models\User;
use App\Notifications\FinalGradePublishedNotification;
use App\Notifications\OrderWorkflowNotification;
use App\Notifications\PracticeNotification;
use App\Notifications\SchoolConfirmedNotification;
use App\Notifications\SlaDigestNotification;
use App\Notifications\WeekCheckedNotification;
use App\Notifications\WeekReturnedNotification;
use App\Notifications\WeekSubmittedNotification;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The single place that creates in-app notifications. Every send is deferred
 * to the committed transaction so a rolled-back action never notifies.
 */
final class PracticeNotificationService
{
    public function weekSubmitted(DiaryWeek $week, User $actor): void
    {
        $diary = $this->diary($week);

        $this->send(
            $this->reviewers($diary, $actor->id),
            new WeekSubmittedNotification($this->params($week), $this->url($diary)),
        );
    }

    public function weekChecked(DiaryWeek $week): void
    {
        $diary = $this->diary($week);
        $this->send(
            [$this->student($diary)],
            new WeekCheckedNotification($this->params($week, [], false), $this->url($diary)),
        );
    }

    public function weekReturned(DiaryWeek $week): void
    {
        $diary = $this->diary($week);
        $this->send(
            [$this->student($diary)],
            new WeekReturnedNotification($this->params($week, [], false), $this->url($diary)),
        );
    }

    /**
     * Only a newly created confirmation notifies; updating a comment is not
     * a new event (088 business rule 6).
     */
    public function schoolConfirmed(DiaryWeek $week, User $actor): void
    {
        $diary = $this->diary($week);

        /** @var Collection<int, User> $recipients */
        $recipients = $this->reviewers($diary, $actor->id);

        $student = $this->student($diary);
        if ($student->id !== $actor->id) {
            $recipients->push($student);
        }

        $this->send(
            $recipients->unique('id')->values()->all(),
            new SchoolConfirmedNotification($this->params($week, [], false), $this->url($diary)),
        );
    }

    public function orderSubmitted(Order $order, ?User $recipient): void
    {
        $this->sendOrder($order, $recipient, 'notifications.orderSubmitted');
    }

    public function orderApproved(Order $order, ?User $recipient): void
    {
        $this->sendOrder($order, $recipient, 'notifications.orderApproved');
    }

    public function orderReturned(Order $order, ?User $recipient): void
    {
        $this->sendOrder($order, $recipient, 'notifications.orderReturned');
    }

    public function orderSigned(Order $order, ?User $recipient): void
    {
        $this->sendOrder($order, $recipient, 'notifications.orderSigned');
    }

    public function orderWithdrawn(Order $order, ?User $recipient): void
    {
        $this->sendOrder($order, $recipient, 'notifications.orderWithdrawn');
    }

    public function orderReopened(Order $order, ?User $recipient): void
    {
        $this->sendOrder($order, $recipient, 'notifications.orderReopened');
    }

    public function orderReverted(Order $order, ?User $recipient): void
    {
        $this->sendOrder($order, $recipient, 'notifications.orderReverted');
    }

    private function sendOrder(Order $order, ?User $recipient, string $key): void
    {
        if ($recipient === null) {
            return;
        }

        $this->send([$recipient], new OrderWorkflowNotification(
            [
                'key' => $key,
                'order_id' => (int) $order->id,
                'number' => $order->number ?? '#'.$order->id,
            ],
            '/orders/'.$order->id,
        ));
    }

    public function gradePublished(Diary $diary): void
    {
        if ($diary->final_grade === null) {
            return;
        }

        $this->send(
            [$this->student($diary)],
            new FinalGradePublishedNotification(
                [
                    'diary_id' => (int) $diary->id,
                    'grade' => number_format($diary->final_grade, 2, '.', ''),
                ],
                $this->url($diary),
            ),
        );
    }

    /**
     * One SLA digest per user per day. A repeat run updates the existing row
     * instead of inserting another one; a changed digest becomes unread again.
     *
     * @param  array{student: int, school: int, pps: int}  $counts
     */
    public function slaDigest(User $recipient, array $counts, CarbonImmutable $date): bool
    {
        $total = array_sum($counts);

        if ($total === 0) {
            return false;
        }

        $key = 'sla:digest:'.$date->toDateString();
        $data = [
            'key' => 'notifications.slaDigest',
            'params' => [
                'student' => $counts['student'],
                'school' => $counts['school'],
                'pps' => $counts['pps'],
                'total' => $total,
            ],
            'url' => '/diaries',
            'dedupe_key' => $key,
        ];

        $existing = DatabaseNotification::query()
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $recipient->id)
            ->where('dedupe_key', $key)
            ->first();

        if ($existing !== null) {
            if ($existing->data != $data) {
                $existing->forceFill(['data' => $data, 'read_at' => null])->save();
            }

            return false;
        }

        $notification = new SlaDigestNotification($data['params'], $data['url'], $key);
        $outbox = $this->enqueue($recipient, $notification);

        DB::afterCommit(static fn () => SendNotificationOutboxJob::dispatch([$outbox->id]));

        return true;
    }

    /**
     * @param  iterable<User>  $recipients
     */
    private function send(iterable $recipients, PracticeNotification $notification): void
    {
        /** @var list<User> $users */
        $users = [];

        foreach ($recipients as $recipient) {
            $users[$recipient->id] = $recipient;
        }

        if ($users === []) {
            return;
        }

        $ids = [];

        foreach ($users as $user) {
            $ids[] = $this->enqueue($user, $notification)->id;
        }

        // The rows are written in the caller's transaction. If the process
        // dies right after the commit, the hourly outbox command still sends.
        DB::afterCommit(static fn () => SendNotificationOutboxJob::dispatch($ids));
    }

    private function enqueue(User $user, PracticeNotification $notification): NotificationOutbox
    {
        /** @var NotificationOutbox $outbox */
        $outbox = NotificationOutbox::query()->create([
            'notification_class' => $notification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'payload' => $notification->toDatabase($user),
            'status' => 'pending',
            'attempts' => 0,
            'error' => null,
            'next_attempt_at' => null,
        ]);

        return $outbox;
    }

    /**
     * @return Collection<int, User>
     */
    private function reviewers(Diary $diary, int $exceptId): Collection
    {
        $diary->loadMissing('reviewers.user');

        return $diary->reviewers
            ->map(static fn ($reviewer): User => $reviewer->user)
            ->filter(static fn (User $user): bool => $user->id !== $exceptId)
            ->values();
    }

    private function student(Diary $diary): User
    {
        $diary->loadMissing('assignment.student');

        return $diary->assignment->student;
    }

    private function diary(DiaryWeek $week): Diary
    {
        $diary = $week->diary;

        if ($diary === null) {
            throw (new ModelNotFoundException)->setModel(Diary::class, [$week->diary_id]);
        }

        $week->setRelation('diary', $diary);

        return $diary;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function params(DiaryWeek $week, array $extra = [], bool $withStudent = true): array
    {
        $diary = $this->diary($week);

        $params = [
            'week' => (int) $week->number,
            'diary_id' => (int) $diary->id,
        ];

        if ($withStudent) {
            $params['student'] = $this->student($diary)->full_name;
        }

        return array_merge($params, $extra);
    }

    private function url(Diary $diary): string
    {
        return '/diaries/'.$diary->id;
    }
}
