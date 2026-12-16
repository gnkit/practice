<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Enums\OrderDocumentStatus;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Exceptions\ApiConflictException;
use App\Exceptions\ReferenceInUseException;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\DataScope;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Order writes that own a transaction, a row lock or a private file.
 * Controllers stay with HTTP concerns (authorize + Resource).
 */
final class OrderService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly OrderApprovalRoute $approvalRoute,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Order
    {
        $periods = $data['periods'] ?? [];
        unset($data['periods']);

        $data['type'] ??= OrderType::Direction->value;
        $data['status'] = OrderStatus::Draft->value;
        $data['locale'] ??= 'kk';
        $data['author_id'] = $actor->id;
        $data['document_status'] = OrderDocumentStatus::None->value;

        $data = $this->normalizePlacement($data, $actor);
        $this->assertPlacement($data, $actor);

        return DB::transaction(function () use ($data, $periods, $actor): Order {
            $route = array_key_exists('approval_route', $data) ? $data['approval_route'] : null;
            unset($data['approval_route']);

            $order = Order::query()->create($data);

            $normalized = $this->approvalRoute->normalizeForSave($order, is_array($route) ? $route : null);
            if ($normalized !== null) {
                $order->forceFill(['approval_route' => $normalized])->save();
            }

            if ($periods !== []) {
                $order->periods()->createMany($periods);
            }

            $this->audit->log($actor, 'order.created', $order, [], [
                'number' => $order->number,
                'type' => $order->type->value,
                'periods' => count($periods),
            ]);

            return $order;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Order $order, array $data, User $actor): Order
    {
        $hasPeriods = array_key_exists('periods', $data);
        $periods = $data['periods'] ?? [];
        unset($data['periods']);

        return DB::transaction(function () use ($order, $data, $hasPeriods, $periods, $actor): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            $data = $this->normalizePlacement($data, $actor, $locked);
            $this->assertPlacement($data, $actor);

            if ($locked->status !== OrderStatus::Draft) {
                throw new ApiConflictException(
                    'order_not_draft',
                    __('messages.orders.not_draft'),
                );
            }

            if (array_key_exists('type', $data)
                && $data['type'] !== $locked->type->value
                && $locked->sections()->exists()) {
                throw ValidationException::withMessages([
                    'type' => __('messages.orders.type_locked_after_sections'),
                ]);
            }

            $before = [
                'number' => $locked->number,
                'periods' => $locked->periods()->count(),
                'has_document' => $locked->document_path !== null,
            ];

            if (array_key_exists('approval_route', $data)) {
                $route = $data['approval_route'];
                $candidate = clone $locked;
                $candidate->fill($data);
                $data['approval_route'] = $this->approvalRoute->normalizeForSave(
                    $candidate,
                    is_array($route) ? $route : null,
                );
            }

            if ($data !== []) {
                $locked->update($data);
            }

            if ($hasPeriods) {
                $locked->periods()->delete();

                if ($periods !== []) {
                    $locked->periods()->createMany($periods);
                }
            }

            $locked->refresh();

            $this->audit->log($actor, 'order.updated', $locked, $before, [
                'number' => $locked->number,
                'periods' => $locked->periods()->count(),
                'has_document' => $locked->document_path !== null,
            ]);

            return $locked;
        });
    }

    public function delete(Order $order, User $actor): void
    {
        $paths = DB::transaction(function () use ($order, $actor): array {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Draft) {
                throw new ApiConflictException(
                    'order_not_draft',
                    __('messages.orders.not_draft'),
                );
            }

            if ($locked->assignments()->exists()) {
                throw new ReferenceInUseException(
                    'reference_in_use',
                    __('messages.orders.in_use'),
                );
            }

            $paths = array_values(array_filter([
                $locked->document_path,
                $locked->generated_docx_path,
                $locked->generated_pdf_path,
            ]));

            $before = [
                'number' => $locked->number,
                'has_document' => $locked->document_path !== null,
            ];

            $locked->delete();
            $this->audit->log($actor, 'order.deleted', $locked, $before, []);

            return $paths;
        });

        // The files are removed only after the row deletion committed.
        foreach ($paths as $path) {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * Non-global staff always keep a placement on an order: null/empty
     * placement fields are filled from the actor's active-role placement;
     * clearing both explicit fields on an existing order is rejected.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizePlacement(array $data, User $actor, ?Order $existing = null): array
    {
        if (DataScope::isGlobalAdmin($actor)) {
            return $data;
        }

        if ($existing !== null
            && array_key_exists('faculty_id', $data)
            && ($data['faculty_id'] === null || $data['faculty_id'] === '')
            && array_key_exists('department_id', $data)
            && ($data['department_id'] === null || $data['department_id'] === '')) {
            throw ValidationException::withMessages([
                'faculty_id' => __('messages.orders.out_of_scope'),
            ]);
        }

        $departmentIds = DataScope::departmentIds($actor);
        $facultyIds = DataScope::facultyIds($actor);

        $department = array_key_exists('department_id', $data)
            ? $data['department_id']
            : $existing?->department_id;
        $faculty = array_key_exists('faculty_id', $data)
            ? $data['faculty_id']
            : $existing?->faculty_id;

        if (($department === null || $department === '') && $departmentIds !== []) {
            $data['department_id'] = $departmentIds[0];
            $department = $departmentIds[0];
        }

        if (($faculty === null || $faculty === '') && $facultyIds !== []) {
            $data['faculty_id'] = $facultyIds[0];
            $faculty = $facultyIds[0];
        }

        // A department-scoped actor gets its faculty from the chosen
        // department so the order always carries a consistent placement.
        if (($faculty === null || $faculty === '') && $department !== null && $department !== '') {
            $departmentFacultyId = DB::table('departments')->where('id', $department)->value('faculty_id');

            if ($departmentFacultyId !== null) {
                $data['faculty_id'] = (int) $departmentFacultyId;
                $faculty = (int) $departmentFacultyId;
            }
        }

        if (($department === null || $department === '')
            && ($faculty === null || $faculty === '')) {
            throw ValidationException::withMessages([
                'faculty_id' => __('messages.orders.out_of_scope'),
                'department_id' => __('messages.orders.out_of_scope'),
            ]);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertPlacement(array $data, User $actor): void
    {
        if (DataScope::isGlobalAdmin($actor)) {
            return;
        }

        $departmentId = isset($data['department_id']) ? (int) $data['department_id'] : null;
        $facultyId = isset($data['faculty_id']) ? (int) $data['faculty_id'] : null;
        $departmentFacultyId = $departmentId !== null
            ? DB::table('departments')->where('id', $departmentId)->value('faculty_id')
            : null;

        $departmentInScope = $departmentId !== null && (
            in_array($departmentId, DataScope::departmentIds($actor), true)
            || ($departmentFacultyId !== null
                && in_array((int) $departmentFacultyId, DataScope::facultyIds($actor), true))
        );

        if ($departmentId !== null && ! $departmentInScope) {
            throw ValidationException::withMessages([
                'department_id' => __('messages.orders.out_of_scope'),
            ]);
        }

        if ($facultyId !== null && $departmentFacultyId !== null
            && $facultyId !== (int) $departmentFacultyId) {
            throw ValidationException::withMessages([
                'faculty_id' => __('messages.orders.out_of_scope'),
            ]);
        }

        if ($facultyId !== null && $departmentId === null
            && ! in_array($facultyId, DataScope::facultyIds($actor), true)) {
            throw ValidationException::withMessages([
                'faculty_id' => __('messages.orders.out_of_scope'),
            ]);
        }
    }

    public function uploadDocument(Order $order, UploadedFile $file, User $actor): Order
    {
        $path = $file->storeAs('orders/'.$order->id, $file->hashName(), 'local');

        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => __('messages.common.file_save_failed'),
            ]);
        }

        try {
            $locked = DB::transaction(function () use ($order, $path, $actor): Order {
                /** @var Order $current */
                $current = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
                $old = $current->document_path;

                $current->update(['document_path' => $path]);
                $this->audit->log($actor, 'order.document_uploaded', $current);

                if ($old !== null && $old !== $path) {
                    DB::afterCommit(static fn () => Storage::disk('local')->delete($old));
                }

                return $current;
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }

        return $locked->refresh();
    }
}
