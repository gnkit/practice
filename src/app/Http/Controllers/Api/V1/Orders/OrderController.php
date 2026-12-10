<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\StoreOrderRequest;
use App\Http\Requests\Orders\UpdateOrderRequest;
use App\Http\Requests\Orders\UploadOrderDocumentRequest;
use App\Http\Resources\OrderResource;
use App\Models\Assignment;
use App\Models\Order;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\DataScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    use ResolvesPerPage;

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Order::class);

        /** @var User $user */
        $user = $request->user();

        $query = Order::query()
            ->with('periods')
            ->withCount(['assignments' => $this->assignmentsCountScope($user)]);

        DataScope::applyToOrders($query, $user);

        $search = $request->string('q')->toString();
        if ($search !== '') {
            $query->where('number', 'like', "%{$search}%");
        }

        $orders = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return OrderResource::collection($orders);
    }

    /**
     * Builds the scoped `assignments_count` relationship so a scoped viewer
     * never learns about assignments outside their own faculties/departments.
     *
     * @return \Closure(Builder<Assignment>): void
     */
    private function assignmentsCountScope(User $user): \Closure
    {
        return static function (Builder $query) use ($user): void {
            DataScope::applyToAssignments($query, $user);
        };
    }

    private function resource(Order $order, User $user): OrderResource
    {
        return new OrderResource(
            $order->load('periods')->loadCount([
                'assignments as assignments_total_count',
                'assignments as assignments_count' => $this->assignmentsCountScope($user),
            ]),
        );
    }

    public function store(StoreOrderRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();
        $periods = $data['periods'] ?? [];
        unset($data['periods']);

        /** @var User $user */
        $user = $request->user();

        /** @var Order $order */
        $order = DB::transaction(function () use ($data, $periods, $user, $audit): Order {
            $order = Order::query()->create($data);

            if ($periods !== []) {
                $order->periods()->createMany($periods);
            }

            $audit->log($user, 'order.created', $order, [], [
                'number' => $order->number,
                'periods' => count($periods),
            ]);

            return $order;
        });

        return $this->resource($order, $user)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Request $request, Order $order): OrderResource
    {
        $this->authorize('view', $order);

        /** @var User $user */
        $user = $request->user();

        return $this->resource($order, $user);
    }

    public function update(
        UpdateOrderRequest $request,
        Order $order,
        AuditLogger $audit,
    ): OrderResource {
        $data = $request->validated();
        $hasPeriods = array_key_exists('periods', $data);
        $periods = $data['periods'] ?? [];
        unset($data['periods']);

        $before = [
            'number' => $order->number,
            'periods' => $order->periods()->count(),
            'has_document' => $order->document_path !== null,
        ];

        /** @var User $user */
        $user = $request->user();

        DB::transaction(function () use ($order, $data, $hasPeriods, $periods, $user, $audit, $before): void {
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

            $audit->log($user, 'order.updated', $order, $before, [
                'number' => $order->number,
                'periods' => $order->periods()->count(),
                'has_document' => $order->document_path !== null,
            ]);
        });

        return $this->resource($order, $user);
    }

    public function destroy(Request $request, Order $order, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $order);

        /** @var string|null $documentPath */
        $documentPath = null;

        $inUse = DB::transaction(function () use ($request, $order, $audit, &$documentPath): bool {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->assignments()->exists()) {
                return true;
            }

            $documentPath = $locked->document_path;
            $before = [
                'number' => $locked->number,
                'has_document' => $documentPath !== null,
            ];

            $locked->delete();
            $audit->log($request->user(), 'order.deleted', $locked, $before, []);

            return false;
        });

        if ($inUse) {
            return response()->json([
                'message' => __('messages.orders.in_use'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        // The file is removed only after the row deletion committed.
        if ($documentPath !== null) {
            Storage::disk('local')->delete($documentPath);
        }

        return response()->noContent();
    }

    public function uploadDocument(
        UploadOrderDocumentRequest $request,
        Order $order,
        AuditLogger $audit,
    ): OrderResource|JsonResponse {
        $file = $request->file('file');

        if ($file === null) {
            return response()->json([
                'message' => __('messages.common.file_missing'),
                'code' => 'file_missing',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        /** @var User $user */
        $user = $request->user();

        /** @var Order $locked */
        $locked = DB::transaction(function () use ($file, $order, $user, $audit): Order {
            /** @var Order $current */
            $current = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $old = $current->document_path;

            $path = $file->storeAs('orders/'.$current->id, $file->hashName(), 'local');

            if ($path === false) {
                throw ValidationException::withMessages([
                    'file' => __('messages.common.file_save_failed'),
                ]);
            }

            $current->update(['document_path' => $path]);
            $audit->log($user, 'order.document_uploaded', $current);

            if ($old !== null && $old !== $path) {
                DB::afterCommit(static fn () => Storage::disk('local')->delete($old));
            }

            return $current;
        });

        return $this->resource($locked->refresh(), $user);
    }

    public function downloadDocument(
        Request $request,
        Order $order,
        AuditLogger $audit,
    ): StreamedResponse {
        $this->authorize('view', $order);

        abort_if($order->document_path === null, Response::HTTP_NOT_FOUND);
        abort_unless(Storage::disk('local')->exists($order->document_path), Response::HTTP_NOT_FOUND);

        $audit->log($request->user(), 'order.document_downloaded', $order);

        return Storage::disk('local')->download($order->document_path);
    }
}
