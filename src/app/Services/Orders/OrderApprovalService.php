<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Enums\UserStatus;
use App\Exceptions\ApiConflictException;
use App\Models\Order;
use App\Models\OrderApproval;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Notifications\PracticeNotificationService;
use App\Support\DataScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Internal order approval workflow (spec 119). Every transition locks the
 * order row and re-checks status/round/step inside the transaction.
 */
final class OrderApprovalService
{
    public function __construct(
        private readonly OrderApprovalRoute $route,
        private readonly OrderReadinessService $readiness,
        private readonly OrderValidationService $validation,
        private readonly AuditLogger $audit,
        private readonly PracticeNotificationService $notifications,
    ) {}

    public function submit(Order $order, User $actor): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Draft) {
                throw new ApiConflictException('order_not_draft', __('messages.orders.not_draft'));
            }

            $this->readiness->assertReadyForSubmit($locked);

            /** @var list<array{role: string, user_id: int|null}>|null $route */
            $route = $locked->approval_route;
            $steps = $this->route->resolveForSubmit($locked, $route);
            $round = $this->route->latestRoundNumber($locked) + 1;

            $isSignerOnly = count($steps) === 1;
            $status = $isSignerOnly ? OrderStatus::Approved : OrderStatus::OnApproval;

            $userNames = User::query()
                ->whereIn('id', array_column($steps, 'user_id'))
                ->get()
                ->mapWithKeys(static fn (User $user): array => [$user->id => $user->full_name]);

            foreach ($steps as $step) {
                OrderApproval::query()->create([
                    'order_id' => $locked->id,
                    'round' => $round,
                    'step' => $step['step'],
                    'role' => $step['role'],
                    'decision' => 'pending',
                    'user_id' => $step['user_id'],
                    'user_name' => $userNames->get($step['user_id']),
                ]);
            }

            $locked->forceFill(['status' => $status])->save();
            $this->audit->log($actor, 'order.submitted', $locked, [], [
                'round' => $round,
                'route' => array_map(static fn (array $step): string => $step['role'], $steps),
            ]);

            $first = OrderApproval::query()
                ->where('order_id', $locked->id)
                ->where('round', $round)
                ->where('step', 1)
                ->with('user')
                ->first();

            if ($first?->user !== null) {
                $this->notifications->orderSubmitted($locked, $first->user);
            }

            if ($status === OrderStatus::Approved) {
                $this->notifyApproved($locked);
            }

            return $locked->refresh();
        });
    }

    public function approve(Order $order, User $actor, ?string $comment): Order
    {
        return DB::transaction(function () use ($order, $actor, $comment): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::OnApproval) {
                throw new ApiConflictException('order_not_on_approval', __('messages.orders.approval.not_on_approval'));
            }

            $pending = $this->route->currentPendingRow($locked);

            if ($pending === null) {
                throw new ApiConflictException('order_no_pending_step', __('messages.orders.approval.not_on_approval'));
            }

            if ($this->route->isSigningStep($locked, $pending)) {
                throw new ApiConflictException('order_step_requires_sign', __('messages.orders.approval.sign_required'));
            }

            if (! $this->actorMatchesStep($actor, $pending)) {
                throw new AuthorizationException(__('messages.orders.approval.not_your_step'));
            }

            $override = $this->route->isAdmin($actor) && $pending->user_id !== $actor->id;

            $pending->forceFill([
                'decision' => 'approved',
                'acted_by_id' => $actor->getKey(),
                'acted_by_name' => $actor->full_name,
                'decided_at' => now(),
                'comment' => $comment,
            ])->save();

            $this->audit->log($actor, 'order.approved', $locked, [], [
                'round' => $pending->round,
                'step' => $pending->step,
                'role' => $pending->role,
                'override' => $override,
            ]);

            if ($override) {
                $pending->loadMissing('user');
                if ($pending->user !== null && $pending->user->id !== $actor->id) {
                    $this->notifications->orderApproved($locked, $pending->user);
                }
            }

            $remainingPending = OrderApproval::query()
                ->where('order_id', $locked->id)
                ->where('round', $pending->round)
                ->where('decision', 'pending')
                ->orderBy('step')
                ->with('user')
                ->get();

            $blocking = $remainingPending->filter(
                fn (OrderApproval $row): bool => ! $this->route->isSigningStep($locked, $row),
            );

            if ($blocking->isEmpty()) {
                $locked->forceFill(['status' => OrderStatus::Approved])->save();
                $this->audit->log($actor, 'order.approval_completed', $locked);

                $signer = $remainingPending->last();
                if ($signer?->user !== null) {
                    $this->notifications->orderSubmitted($locked, $signer->user);
                }

                $this->notifyApproved($locked);
            } else {
                // The approval sheet changed even though the order status did
                // not: touch the order so document_stale flips (D9).
                $locked->touch();
                $next = $blocking->first();
                if ($next->user !== null) {
                    $this->notifications->orderSubmitted($locked, $next->user);
                }
            }

            return $locked->refresh();
        });
    }

    public function returnToDraft(Order $order, User $actor, string $comment): Order
    {
        return DB::transaction(function () use ($order, $actor, $comment): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::OnApproval) {
                throw new ApiConflictException('order_not_on_approval', __('messages.orders.approval.not_on_approval'));
            }

            $pending = $this->route->currentPendingRow($locked);

            if ($pending === null) {
                throw new ApiConflictException('order_no_pending_step', __('messages.orders.approval.not_on_approval'));
            }

            $canReturn = $this->route->isAdmin($actor)
                || OrderApproval::query()
                    ->where('order_id', $locked->id)
                    ->where('round', $pending->round)
                    ->where('user_id', $actor->id)
                    ->where('role', $actor->activeRole())
                    ->exists();

            if (! $canReturn) {
                throw new AuthorizationException(__('messages.orders.approval.not_your_step'));
            }

            $override = $this->route->isAdmin($actor) && $pending->user_id !== $actor->id;

            $pending->forceFill([
                'decision' => 'returned',
                'acted_by_id' => $actor->getKey(),
                'acted_by_name' => $actor->full_name,
                'decided_at' => now(),
                'comment' => $comment,
            ])->save();

            $locked->forceFill(['status' => OrderStatus::Draft])->save();
            $this->audit->log($actor, 'order.returned', $locked, [], [
                'round' => $pending->round,
                'step' => $pending->step,
                'role' => $pending->role,
                'override' => $override,
            ]);

            if ($override) {
                $pending->loadMissing('user');
                if ($pending->user !== null && $pending->user->id !== $actor->id) {
                    $this->notifications->orderReturned($locked, $pending->user);
                }
            }
            $this->notifyAuthor($locked, 'orderReturned');

            return $locked->refresh();
        });
    }

    public function withdraw(Order $order, User $actor): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::OnApproval) {
                throw new ApiConflictException('order_not_on_approval', __('messages.orders.approval.not_on_approval'));
            }

            $allowed = $this->route->isAdmin($actor)
                || ($actor->can('orders.manage') && DataScope::canManageOrder($actor, $locked));

            if (! $allowed) {
                throw new AuthorizationException(__('messages.orders.approval.not_allowed'));
            }

            $round = $this->route->latestRoundNumber($locked);
            $pending = $this->route->currentPendingRow($locked);

            OrderApproval::query()
                ->where('order_id', $locked->id)
                ->where('round', $round)
                ->where('decision', 'pending')
                ->update([
                    'decision' => 'withdrawn',
                    'acted_by_id' => $actor->getKey(),
                    'acted_by_name' => $actor->full_name,
                    'decided_at' => now(),
                    'updated_at' => now(),
                ]);

            $locked->forceFill(['status' => OrderStatus::Draft])->save();
            $this->audit->log($actor, 'order.withdrawn', $locked, [], ['round' => $round]);

            if ($pending !== null) {
                $pending->loadMissing('user');
                if ($pending->user !== null) {
                    $this->notifications->orderWithdrawn($locked, $pending->user);
                }
            }

            return $locked->refresh();
        });
    }

    public function reopen(Order $order, User $actor, string $reason): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Approved) {
                throw new ApiConflictException('order_not_approved', __('messages.orders.approval.not_approved'));
            }

            $allowed = $this->route->isAdmin($actor)
                || ($actor->activeRole() === 'academic_office' && $actor->can('orders.register'));

            if (! $allowed) {
                throw new AuthorizationException(__('messages.orders.approval.not_allowed'));
            }

            if ($locked->assignments()->exists()) {
                throw new ApiConflictException('order_has_assignments', __('messages.orders.in_use'));
            }

            $before = [
                'number' => $locked->number,
                'registered_at' => $locked->registered_at?->toDateString(),
            ];

            $locked->forceFill([
                'status' => OrderStatus::Draft,
                'number' => null,
                'registered_at' => null,
            ])->save();
            $this->audit->log($actor, 'order.reopened', $locked, $before, ['reason' => $reason]);
            $this->notifyAuthor($locked, 'orderReopened');

            return $locked->refresh();
        });
    }

    /**
     * @param  array{number: string, registered_at: string}  $data
     */
    public function sign(Order $order, User $actor, array $data): Order
    {
        return DB::transaction(function () use ($order, $actor, $data): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Approved) {
                throw new ApiConflictException('order_not_approved', __('messages.orders.approval.not_approved'));
            }

            $rows = $this->route->latestRoundRows($locked);

            if ($rows === []) {
                throw new ApiConflictException('order_no_pending_step', __('messages.orders.approval.not_approved'));
            }

            /** @var OrderApproval $signerRow */
            $signerRow = $rows[count($rows) - 1];

            if ($signerRow->decision !== 'pending') {
                throw new ApiConflictException('order_already_signed', __('messages.orders.approval.not_approved'));
            }

            if (! $this->actorMatchesStep($actor, $signerRow)) {
                throw new AuthorizationException(__('messages.orders.approval.not_your_step'));
            }

            $this->validation->assertCanGenerate($locked);
            $this->validation->assertCanSign($locked);

            $override = $this->route->isAdmin($actor) && $signerRow->user_id !== $actor->id;

            $before = [
                'number' => $locked->number,
                'registered_at' => $locked->registered_at?->toDateString(),
            ];

            $signerRow->forceFill([
                'decision' => 'approved',
                'acted_by_id' => $actor->getKey(),
                'acted_by_name' => $actor->full_name,
                'decided_at' => now(),
            ])->save();

            try {
                $locked->forceFill([
                    'number' => $data['number'],
                    'registered_at' => $data['registered_at'],
                    'status' => OrderStatus::Signed,
                ])->save();
            } catch (UniqueConstraintViolationException) {
                // Validation checked uniqueness on read; a concurrent sign of
                // another order can still hit the DB unique index. Keep the
                // same 422 contract as SignOrderRequest.
                throw ValidationException::withMessages([
                    'number' => __('validation.unique', [
                        'attribute' => __('validation.attributes.number'),
                    ]),
                ]);
            }

            $this->audit->log($actor, 'order.signed', $locked, $before, [
                'number' => $locked->number,
                'registered_at' => $locked->registered_at?->toDateString(),
                'override' => $override,
            ]);

            if ($override) {
                $signerRow->loadMissing('user');
                if ($signerRow->user !== null && $signerRow->user->id !== $actor->id) {
                    $this->notifications->orderSigned($locked, $signerRow->user);
                }
            }
            $this->notifyAuthor($locked, 'orderSigned');

            return $locked->refresh();
        });
    }

    public function revertSign(Order $order, User $actor): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Signed) {
                throw new ApiConflictException('order_not_signed', __('messages.orders.not_signed'));
            }

            if (! $this->route->isAdmin($actor) || ! $actor->can('orders.revert_sign')) {
                throw new AuthorizationException(__('messages.orders.approval.not_allowed'));
            }

            $rows = $this->route->latestRoundRows($locked);

            if ($rows === []) {
                throw new ApiConflictException('order_no_pending_step', __('messages.orders.approval.not_approved'));
            }

            /** @var OrderApproval $signerRow */
            $signerRow = $rows[count($rows) - 1];
            $signerRow->forceFill([
                'decision' => 'pending',
                'acted_by_id' => null,
                'acted_by_name' => null,
                'decided_at' => null,
                'comment' => null,
            ])->save();

            $before = [
                'number' => $locked->number,
                'registered_at' => $locked->registered_at?->toDateString(),
            ];

            $locked->forceFill(['status' => OrderStatus::Approved])->save();
            $this->audit->log($actor, 'order.signature_reverted', $locked, $before, []);

            $this->notifyAuthor($locked, 'orderReverted');
            $signerRow->loadMissing('user');
            if ($signerRow->user !== null) {
                $this->notifications->orderReverted($locked, $signerRow->user);
            }

            return $locked->refresh();
        });
    }

    private function actorMatchesStep(User $actor, OrderApproval $row): bool
    {
        if ($this->route->isAdmin($actor)) {
            return true;
        }

        if ($row->user_id !== $actor->id) {
            return false;
        }

        if ($actor->activeRole() !== $row->role) {
            return false;
        }

        $order = $row->order;

        return $order !== null
            && $actor->can('orders.approve')
            && DataScope::canViewOrder($actor, $order);
    }

    private function notifyApproved(Order $order): void
    {
        $sent = [];

        $author = $order->author;
        if ($author !== null) {
            $this->notifications->orderApproved($order, $author);
            $sent[$author->id] = true;
        }

        foreach ($this->usersWithRole('academic_office') as $officeUser) {
            if (! isset($sent[$officeUser->id])) {
                $this->notifications->orderApproved($order, $officeUser);
            }
        }
    }

    private function notifyAuthor(Order $order, string $method): void
    {
        $order->loadMissing('author');
        $author = $order->author;

        if ($author === null) {
            return;
        }

        match ($method) {
            'orderReturned' => $this->notifications->orderReturned($order, $author),
            'orderReopened' => $this->notifications->orderReopened($order, $author),
            'orderSigned' => $this->notifications->orderSigned($order, $author),
            'orderReverted' => $this->notifications->orderReverted($order, $author),
            default => $this->notifications->orderApproved($order, $author),
        };
    }

    /**
     * @return list<User>
     */
    private function usersWithRole(string $role): array
    {
        /** @var list<User> $users */
        $users = User::query()
            ->where('status', UserStatus::Active->value)
            ->role($role)
            ->get()
            ->all();

        return $users;
    }
}
