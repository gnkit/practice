<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\UserStatus;
use App\Exceptions\OrderReadinessException;
use App\Models\Order;
use App\Models\OrderApproval;
use App\Models\Role;
use App\Models\User;
use App\Support\DataScope;
use Illuminate\Support\Collection;
use Spatie\Permission\Exceptions\RoleDoesNotExist;

/**
 * Resolves and validates the per-order approval route. The template order is
 * fixed (config orders.approval_route); a draft only picks a subset and a
 * concrete user per enabled step. The last enabled step is the signer.
 */
final class OrderApprovalRoute
{
    /**
     * @return list<array{role: string, default: bool}>
     */
    public function template(): array
    {
        /** @var list<array{role: string, default: bool}> $route */
        $route = config('orders.approval_route', []);

        return $route;
    }

    /**
     * @return list<string>
     */
    public function roles(): array
    {
        return array_values(array_map(
            static fn (array $step): string => $step['role'],
            $this->template(),
        ));
    }

    /**
     * @return list<array{role: string, default: bool}>
     */
    public function defaults(): array
    {
        return array_values(array_filter(
            $this->template(),
            static fn (array $step): bool => $step['default'] === true,
        ));
    }

    /**
     * @return list<array{role: string, user_id: int|null}>
     */
    public function defaultRoute(): array
    {
        return array_map(
            static fn (array $step): array => ['role' => $step['role'], 'user_id' => null],
            $this->defaults(),
        );
    }

    /**
     * The route shown in the detail payload: saved route or config defaults
     * when the draft has never touched the route (null).
     *
     * @return list<array{role: string, user_id: int|null}>
     */
    public function effectiveRoute(Order $order): array
    {
        $route = $order->approval_route;

        if ($route === null) {
            return $this->defaultRoute();
        }

        return array_values($route);
    }

    /**
     * Validates a saved draft route. Null means "not configured yet"; an
     * explicitly provided route must have known roles, existing users and
     * no duplicate role. Missing users are allowed in draft, but submit
     * requires them.
     *
     * @param  array<int, mixed>|null  $route
     * @return list<array{role: string, user_id: int|null}>|null
     */
    public function normalizeForSave(Order $order, ?array $route): ?array
    {
        if ($route === null) {
            return null;
        }

        /** @var list<array{code: string, field: string, message: string}> $errors */
        $errors = [];

        if ($route === []) {
            $errors[] = $this->error('approval_route', 'no_approval_steps', __('messages.orders.approval.no_steps'));
            $normalized = [];
        } else {
            $normalized = $this->collectRoute($order, $route, false, $errors);
        }

        if ($errors !== []) {
            throw new OrderReadinessException($errors);
        }

        return $normalized;
    }

    /**
     * Validates the route and returns the ordered steps for submit.
     * All route errors are aggregated into one 422 payload.
     *
     * @param  list<array{role: string, user_id: int|null}>|null  $route
     * @return list<array{step: int, role: string, user_id: int}>
     */
    public function resolveForSubmit(Order $order, ?array $route): array
    {
        if ($route === null) {
            $route = $this->defaultRoute();
        }

        /** @var list<array{code: string, field: string, message: string}> $errors */
        $errors = [];

        if ($route === []) {
            $errors[] = $this->error('approval_route', 'no_approval_steps', __('messages.orders.approval.no_steps'));
        }

        $roles = [];
        foreach ($route as $entry) {
            if (is_array($entry) && isset($entry['role']) && is_string($entry['role'])) {
                $roles[] = $entry['role'];
            }
        }

        if (in_array('department_head', $roles, true)
            && ($order->department_id === null || $order->department_id === 0)) {
            $errors[] = $this->error('department_id', 'department_required_for_head', __('messages.orders.approval.department_required'));
        }

        if (in_array('dean', $roles, true)
            && ($order->faculty_id === null || $order->faculty_id === 0)) {
            $errors[] = $this->error('faculty_id', 'faculty_required_for_dean', __('messages.orders.approval.faculty_required'));
        }

        $normalized = $route === []
            ? []
            : $this->collectRoute($order, $route, true, $errors);

        if ($errors !== []) {
            throw new OrderReadinessException($errors);
        }

        $steps = [];
        $stepNo = 1;

        foreach ($normalized as $entry) {
            $steps[] = [
                'step' => $stepNo++,
                'role' => $entry['role'],
                'user_id' => (int) $entry['user_id'],
            ];
        }

        return $steps;
    }

    /**
     * @param  array<int, mixed>  $route
     * @param  list<array{code: string, field: string, message: string}>  $errors
     * @return list<array{role: string, user_id: int|null}>
     */
    private function collectRoute(Order $order, array $route, bool $requireUsers, array &$errors): array
    {
        /** @var array<string, int> $orderIndex */
        $orderIndex = array_flip($this->roles());
        $seen = [];
        $normalized = [];

        foreach (array_values($route) as $position => $entry) {
            if (! is_array($entry)) {
                $errors[] = $this->error('approval_route', 'invalid_approval_route', __('messages.orders.approval.invalid_route'));

                continue;
            }

            $role = isset($entry['role']) && is_string($entry['role']) ? $entry['role'] : '';
            $userId = $entry['user_id'] ?? null;
            $userId = $userId === null || $userId === '' ? null : (int) $userId;

            if (! isset($orderIndex[$role])) {
                $errors[] = $this->error('approval_route.'.$position.'.role', 'unknown_approval_role', __('messages.orders.approval.unknown_role'));

                continue;
            }

            if (isset($seen[$role])) {
                $errors[] = $this->error('approval_route.'.$position.'.role', 'approval_step_duplicate', __('messages.orders.approval.duplicate_role'));

                continue;
            }

            $seen[$role] = true;

            if ($userId !== null) {
                $user = User::query()->find($userId);

                if ($user === null || $user->status !== UserStatus::Active || ! $user->hasRole($role)) {
                    $errors[] = $this->error('approval_route.'.$position.'.user_id', 'approver_invalid', __('messages.orders.approval.invalid_approver'));
                } elseif (! $this->roleCanApprove($role)) {
                    $errors[] = $this->error(
                        'approval_route.'.$position.'.user_id',
                        'approver_permission_missing',
                        __('messages.orders.approval.approver_permission_missing'),
                    );
                } elseif (! DataScope::canViewOrder($user, $order)) {
                    $errors[] = $this->error('approval_route.'.$position.'.user_id', 'approver_out_of_scope', __('messages.orders.approval.approver_out_of_scope'));
                }
            }

            $normalized[] = ['role' => $role, 'user_id' => $userId];
        }

        usort($normalized, static function (array $a, array $b) use ($orderIndex): int {
            return $orderIndex[$a['role']] <=> $orderIndex[$b['role']];
        });

        if ($requireUsers) {
            foreach ($normalized as $position => $entry) {
                if ($entry['user_id'] === null) {
                    $errors[] = $this->error('approval_route.'.$position.'.user_id', 'approver_required', __('messages.orders.approval.approver_required'));
                }
            }
        }

        return $normalized;
    }

    /**
     * @return array{code: string, field: string, message: string}
     */
    private function error(string $field, string $code, string $message): array
    {
        return ['code' => $code, 'field' => $field, 'message' => (string) $message];
    }

    private function roleCanApprove(string $role): bool
    {
        try {
            return Role::findByName($role, 'web')->hasPermissionTo('orders.approve');
        } catch (RoleDoesNotExist) {
            return false;
        }
    }

    /**
     * @return array<int, OrderApproval>
     */
    public function latestRoundRows(Order $order): array
    {
        /** @var Collection<int, OrderApproval> $rows */
        $rows = OrderApproval::query()
            ->where('order_id', $order->id)
            ->where('round', $this->latestRoundNumber($order))
            ->orderBy('step')
            ->with(['user', 'actedBy'])
            ->get();

        return $rows->all();
    }

    public function latestRoundNumber(Order $order): int
    {
        return (int) OrderApproval::query()->where('order_id', $order->id)->max('round');
    }

    public function currentPendingRow(Order $order): ?OrderApproval
    {
        return OrderApproval::query()
            ->where('order_id', $order->id)
            ->where('round', $this->latestRoundNumber($order))
            ->where('decision', 'pending')
            ->orderBy('step')
            ->first();
    }

    public function isSigningStep(Order $order, OrderApproval $row): bool
    {
        $max = (int) OrderApproval::query()
            ->where('order_id', $order->id)
            ->where('round', $row->round)
            ->max('step');

        return $row->step === $max;
    }

    public function isAdmin(User $actor): bool
    {
        return $actor->activeRole() === 'admin';
    }

    /**
     * Request-level pre-check so a wrong actor gets 403 before 422 validation.
     * The service re-checks the same rule under the order lock.
     */
    public function actorCanApprovePending(User $actor, Order $order): bool
    {
        if ($this->isAdmin($actor)) {
            return true;
        }

        $pending = $this->currentPendingRow($order);

        if ($pending === null || $this->isSigningStep($order, $pending)) {
            // Let the service return the specific 409 conflict.
            return true;
        }

        return $pending->user_id === $actor->id
            && $pending->role === $actor->activeRole();
    }

    public function actorAssignedToRound(User $actor, Order $order): bool
    {
        if ($this->isAdmin($actor)) {
            return true;
        }

        $pending = $this->currentPendingRow($order);

        if ($pending === null) {
            return true;
        }

        return OrderApproval::query()
            ->where('order_id', $order->id)
            ->where('round', $pending->round)
            ->where('user_id', $actor->id)
            ->where('role', $actor->activeRole())
            ->exists();
    }

    public function actorCanSignPending(User $actor, Order $order): bool
    {
        if ($this->isAdmin($actor)) {
            return true;
        }

        $rows = $this->latestRoundRows($order);

        if ($rows === []) {
            return true;
        }

        $signer = $rows[count($rows) - 1];

        if ($signer->decision !== 'pending') {
            return true;
        }

        return $signer->user_id === $actor->id
            && $signer->role === $actor->activeRole();
    }
}
