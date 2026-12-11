<?php

declare(strict_types=1);

namespace App\Services\Orders;

use App\Exceptions\ReferenceInUseException;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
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
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, User $actor): Order
    {
        $periods = $data['periods'] ?? [];
        unset($data['periods']);

        return DB::transaction(function () use ($data, $periods, $actor): Order {
            $order = Order::query()->create($data);

            if ($periods !== []) {
                $order->periods()->createMany($periods);
            }

            $this->audit->log($actor, 'order.created', $order, [], [
                'number' => $order->number,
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

        $before = [
            'number' => $order->number,
            'periods' => $order->periods()->count(),
            'has_document' => $order->document_path !== null,
        ];

        DB::transaction(function () use ($order, $data, $hasPeriods, $periods, $actor, $before): void {
            if ($data !== []) {
                $order->update($data);
            }

            if ($hasPeriods) {
                $order->periods()->delete();

                if ($periods !== []) {
                    $order->periods()->createMany($periods);
                }
            }

            $order->refresh();

            $this->audit->log($actor, 'order.updated', $order, $before, [
                'number' => $order->number,
                'periods' => $order->periods()->count(),
                'has_document' => $order->document_path !== null,
            ]);
        });

        return $order;
    }

    public function delete(Order $order, User $actor): void
    {
        $documentPath = DB::transaction(function () use ($order, $actor): ?string {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->assignments()->exists()) {
                throw new ReferenceInUseException(
                    'reference_in_use',
                    __('messages.orders.in_use'),
                );
            }

            $documentPath = $locked->document_path;
            $before = [
                'number' => $locked->number,
                'has_document' => $documentPath !== null,
            ];

            $locked->delete();
            $this->audit->log($actor, 'order.deleted', $locked, $before, []);

            return $documentPath;
        });

        // The file is removed only after the row deletion committed.
        if ($documentPath !== null) {
            Storage::disk('local')->delete($documentPath);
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
