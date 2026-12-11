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
use App\Services\Orders\OrderService;
use App\Support\DataScope;
use App\Support\SearchTerm;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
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
        $pattern = SearchTerm::pattern($search);
        if ($pattern !== null) {
            $query->where('number', 'like', $pattern);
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

    public function store(StoreOrderRequest $request, OrderService $service): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $order = $service->create($request->validated(), $user);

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
        OrderService $service,
    ): OrderResource {
        /** @var User $user */
        $user = $request->user();

        $order = $service->update($order, $request->validated(), $user);

        return $this->resource($order, $user);
    }

    public function destroy(Request $request, Order $order, OrderService $service): Response
    {
        $this->authorize('delete', $order);

        /** @var User $user */
        $user = $request->user();

        $service->delete($order, $user);

        return response()->noContent();
    }

    public function uploadDocument(
        UploadOrderDocumentRequest $request,
        Order $order,
        OrderService $service,
    ): OrderResource {
        // The request validates `file` as required; the guard only narrows the
        // type for the service call.
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, Response::HTTP_UNPROCESSABLE_ENTITY);

        /** @var User $user */
        $user = $request->user();

        return $this->resource($service->uploadDocument($order, $file, $user), $user);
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
