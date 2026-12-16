<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderApproval;
use App\Models\User;
use App\Support\DataScope;
use App\Support\LocalizedName;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Order $order */
        $order = $this->resource;
        $user = $request->user();
        $pendingRow = $this->pendingRow($order);

        return [
            'id' => $order->id,
            'number' => $order->number,
            'type' => $order->type->value,
            'status' => $order->status->value,
            'faculty_id' => $order->faculty_id,
            'department_id' => $order->department_id,
            'academic_year' => $order->academic_year,
            'semester' => $order->semester,
            'practice_type_id' => $order->practice_type_id,
            'practice_type' => $this->whenLoaded('practiceType', fn () => $order->practiceType === null ? null : [
                'id' => $order->practiceType->id,
                'code' => $order->practiceType->code,
                'name' => LocalizedName::resolve(
                    $order->practiceType->name_ru,
                    $order->practiceType->name_kk,
                    $order->practiceType->name_en,
                ),
            ]),
            'faculty' => $this->whenLoaded('faculty', fn () => $order->faculty === null ? null : [
                'id' => $order->faculty->id,
                'name' => LocalizedName::resolve(
                    $order->faculty->name_ru,
                    $order->faculty->name_kk,
                    $order->faculty->name_en,
                ),
            ]),
            'department' => $this->whenLoaded('department', fn () => $order->department === null ? null : [
                'id' => $order->department->id,
                'name' => LocalizedName::resolve(
                    $order->department->name_ru,
                    $order->department->name_kk,
                    $order->department->name_en,
                ),
            ]),
            'period_starts_on' => $order->getAttribute('period_starts_on'),
            'period_ends_on' => $order->getAttribute('period_ends_on'),
            'locale' => $order->locale,
            'title' => $order->title,
            'registered_at' => $order->registered_at?->toDateString(),
            'document_status' => $order->document_status->value,
            'document_error' => $order->document_error,
            'has_document' => $order->document_path !== null,
            'has_docx' => $order->generated_docx_path !== null,
            'has_pdf' => $order->generated_pdf_path !== null,
            'document_generated_at' => $order->generated_at?->toIso8601String(),
            'document_stale' => $this->documentStale($order),
            'assignments_count' => (int) $order->getAttribute('assignments_count'),
            'students_count' => (int) $order->getAttribute('students_count'),
            'sections_count' => (int) $order->getAttribute('sections_count'),
            'approval_round' => $this->latestRoundNumber($order),
            'current_approver_role' => $pendingRow?->role,
            'current_approver_name' => $pendingRow === null
                ? null
                : ($pendingRow->user_name ?? ($pendingRow->user !== null ? $pendingRow->user->full_name : null)),
            'can_edit' => $user !== null && $user->can('update', $order),
            'can_delete' => $user !== null
                && $user->can('delete', $order)
                && (int) $order->getAttribute('assignments_total_count') === 0,
            'can_submit' => $user !== null && $user->can('submit', $order),
            'can_approve' => $user !== null && $this->canApproveCurrent($order, $user),
            'can_return' => $user !== null && $this->canReturnCurrent($order, $user),
            'can_sign' => $user !== null && $this->canSignNow($order, $user),
            'can_withdraw' => $user !== null && $user->can('withdraw', $order),
            'can_reopen' => $user !== null && $this->canReopen($order, $user),
            'can_revert_sign' => $user !== null && $user->can('revertSign', $order),
            'author' => $this->whenLoaded('author', fn () => $order->author === null ? null : [
                'id' => $order->author->id,
                'full_name' => $order->author->full_name,
            ]),
            'periods' => OrderPeriodResource::collection($this->whenLoaded('periods')),
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }

    /** @return Collection<int, OrderApproval> */
    private function loadedApprovals(Order $order): Collection
    {
        if ($order->relationLoaded('approvals')) {
            return $order->approvals;
        }

        return $order->approvals()->with(['user', 'actedBy'])->get();
    }

    private function latestRoundNumber(Order $order): int
    {
        $rows = $this->loadedApprovals($order);

        return (int) ($rows->max('round') ?? 0);
    }

    private function pendingRow(Order $order): ?OrderApproval
    {
        $round = $this->latestRoundNumber($order);

        /** @var OrderApproval|null $row */
        $row = $this->loadedApprovals($order)
            ->where('round', $round)
            ->where('decision', 'pending')
            ->sortBy('step')
            ->first();

        return $row;
    }

    private function signerRow(Order $order): ?OrderApproval
    {
        $round = $this->latestRoundNumber($order);

        /** @var OrderApproval|null $row */
        $row = $this->loadedApprovals($order)
            ->where('round', $round)
            ->sortBy('step')
            ->last();

        return $row;
    }

    private ?bool $canViewCache = null;

    private function canViewOrder(Order $order, User $user): bool
    {
        return $this->canViewCache ??= DataScope::canViewOrder($user, $order);
    }

    private function isAdmin(User $user): bool
    {
        return $user->activeRole() === 'admin';
    }

    private function canReopen(Order $order, User $user): bool
    {
        if ($order->status !== OrderStatus::Approved) {
            return false;
        }

        if ($user->activeRole() === 'admin') {
            return true;
        }

        return $user->activeRole() === 'academic_office'
            && $user->can('orders.register')
            && $this->canViewOrder($order, $user);
    }

    private function canApproveCurrent(Order $order, User $user): bool
    {
        if ($order->status !== OrderStatus::OnApproval
            || ! $user->can('orders.approve')
            || ! $this->canViewOrder($order, $user)) {
            return false;
        }

        $pending = $this->pendingRow($order);

        if ($pending === null) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        return $pending->user_id === $user->id && $pending->role === $user->activeRole();
    }

    private function canReturnCurrent(Order $order, User $user): bool
    {
        if ($order->status !== OrderStatus::OnApproval
            || ! $user->can('orders.approve')
            || ! $this->canViewOrder($order, $user)) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        $round = $this->latestRoundNumber($order);

        return $this->loadedApprovals($order)
            ->where('round', $round)
            ->contains(fn (OrderApproval $row): bool => $row->user_id === $user->id
                && $row->role === $user->activeRole());
    }

    private function canSignNow(Order $order, User $user): bool
    {
        if ($order->status !== OrderStatus::Approved
            || ! $user->can('orders.approve')
            || ! $this->canViewOrder($order, $user)) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        $signer = $this->signerRow($order);

        return $signer !== null
            && $signer->decision === 'pending'
            && $signer->user_id === $user->id
            && $signer->role === $user->activeRole();
    }

    /**
     * True when the generated document predates the latest content edit.
     * Only the detail payload (sections loaded) can tell; lists report false.
     * Compared at second granularity: saving the generation itself touches
     * `orders.updated_at` in the same second as `generated_at`.
     */
    private function documentStale(Order $order): bool
    {
        if ($order->generated_at === null || ! $order->relationLoaded('sections')) {
            return false;
        }

        $generatedAt = $order->generated_at->copy()->startOfSecond();
        $latest = $order->generated_at;
        $consider = static function ($candidate) use (&$latest): void {
            if ($candidate !== null && $candidate->isAfter($latest)) {
                $latest = $candidate;
            }
        };

        $consider($order->updated_at);
        foreach ($order->sections as $section) {
            $consider($section->updated_at);
            foreach ($section->groups as $group) {
                $consider($group->updated_at);
                foreach ($group->students as $student) {
                    $consider($student->updated_at);
                }
            }
        }

        return $latest->copy()->startOfSecond()->isAfter($generatedAt);
    }
}
