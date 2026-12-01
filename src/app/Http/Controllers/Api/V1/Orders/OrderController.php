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

        /** @var Order $order */
        $order = DB::transaction(function () use ($data, $periods): Order {
            $order = Order::query()->create($data);

            if ($periods !== []) {
                $order->periods()->createMany($periods);
            }

            return $order;
        });

        /** @var User $user */
        $user = $request->user();

        $audit->log($user, 'order.created', $order, [], [
            'number' => $order->number,
            'periods' => count($periods),
        ]);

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

        DB::transaction(function () use ($order, $data, $hasPeriods, $periods): void {
            if ($data !== []) {
                $order->update($data);
            }

            if ($hasPeriods) {
                $order->periods()->delete();

                if ($periods !== []) {
                    $order->periods()->createMany($periods);
                }
            }
        });

        /** @var User $user */
        $user = $request->user();

        $order->refresh();

        $audit->log($user, 'order.updated', $order, $before, [
            'number' => $order->number,
            'periods' => $order->periods()->count(),
            'has_document' => $order->document_path !== null,
        ]);

        return $this->resource($order, $user);
    }

    public function destroy(Request $request, Order $order, AuditLogger $audit): Response|JsonResponse
    {
        $this->authorize('delete', $order);

        if ($order->assignments()->exists()) {
            return response()->json([
                'message' => __('messages.orders.in_use'),
                'code' => 'reference_in_use',
            ], Response::HTTP_CONFLICT);
        }

        $documentPath = $order->document_path;
        $before = [
            'number' => $order->number,
            'has_document' => $documentPath !== null,
        ];

        DB::transaction(function () use ($request, $order, $audit, $before): void {
            $order->delete();

            $audit->log($request->user(), 'order.deleted', $order, $before, []);
        });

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

        $old = $order->document_path;

        $path = $file->storeAs('orders/'.$order->id, $file->hashName(), 'local');

        if ($path === false) {
            return response()->json([
                'message' => __('messages.common.file_save_failed'),
                'code' => 'file_save_failed',
            ], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $order->update(['document_path' => $path]);

        // The old document is removed only after the new one is saved.
        if ($old !== null && $old !== $path) {
            Storage::disk('local')->delete($old);
        }

        $audit->log($request->user(), 'order.document_uploaded', $order);

        /** @var User $user */
        $user = $request->user();

        return $this->resource($order->refresh(), $user);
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
