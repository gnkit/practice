<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\OrderDocumentStatus;
use App\Models\Order;
use App\Services\Orders\OrderDocumentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

final class GenerateOrderDocument implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 2;

    public int $timeout = 300;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $orderId)
    {
        $this->onQueue((string) config('orders.queue', 'exports'));
    }

    public function uniqueId(): string
    {
        return 'order-document:'.$this->orderId;
    }

    public function handle(OrderDocumentService $service): void
    {
        $order = Order::query()->find($this->orderId);

        if ($order === null) {
            return;
        }

        $service->generateNow($order);
    }

    public function failed(Throwable $exception): void
    {
        Order::query()->whereKey($this->orderId)->update([
            'document_status' => OrderDocumentStatus::Failed,
            'document_error' => __('messages.orders.document_failed'),
        ]);
    }
}
