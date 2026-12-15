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
use Illuminate\Auth\Access\AuthorizationException;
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
        private readonly OrderValidationService $validation,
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

        if (! array_key_exists('department_id', $data)
            && $actor->department_id !== null
            && in_array((int) $actor->department_id, DataScope::departmentIds($actor), true)) {
            $data['department_id'] = $actor->department_id;
        }

        if (! array_key_exists('faculty_id', $data)
            && $actor->faculty_id !== null
            && in_array((int) $actor->faculty_id, DataScope::facultyIds($actor), true)) {
            $data['faculty_id'] = $actor->faculty_id;
        }

        $this->assertPlacement($data, $actor);

        if (! DataScope::isGlobalAdmin($actor) && ! DataScope::hasWritePlacement($actor)) {
            throw new AuthorizationException(__('messages.orders.out_of_scope'));
        }

        return DB::transaction(function () use ($data, $periods, $actor): Order {
            $order = Order::query()->create($data);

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
        $this->assertPlacement($data, $actor);

        $hasPeriods = array_key_exists('periods', $data);
        $periods = $data['periods'] ?? [];
        unset($data['periods']);

        return DB::transaction(function () use ($order, $data, $hasPeriods, $periods, $actor): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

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

    /**
     * @param  array{number: string, registered_at: string}  $data
     */
    public function sign(Order $order, array $data, User $actor): Order
    {
        return DB::transaction(function () use ($order, $data, $actor): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== OrderStatus::Draft) {
                throw new ApiConflictException(
                    'order_not_draft',
                    __('messages.orders.not_draft'),
                );
            }

            $this->validation->assertCanGenerate($locked);
            $this->validation->assertCanSign($locked);

            $before = [
                'number' => $locked->number,
                'registered_at' => $locked->registered_at?->toDateString(),
            ];

            $locked->forceFill([
                'number' => $data['number'],
                'registered_at' => $data['registered_at'],
                'status' => OrderStatus::Signed,
            ])->save();

            $this->audit->log($actor, 'order.signed', $locked, $before, [
                'number' => $locked->number,
                'registered_at' => $locked->registered_at?->toDateString(),
            ]);

            return $locked->refresh();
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
