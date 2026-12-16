<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Orders;

use App\Enums\OrderDocumentStatus;
use App\Enums\OrderStatus;
use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Orders\ApproveOrderRequest;
use App\Http\Requests\Orders\ReopenOrderRequest;
use App\Http\Requests\Orders\ReturnOrderRequest;
use App\Http\Requests\Orders\RevertSignOrderRequest;
use App\Http\Requests\Orders\SignOrderRequest;
use App\Http\Requests\Orders\StoreOrderRequest;
use App\Http\Requests\Orders\SubmitOrderRequest;
use App\Http\Requests\Orders\UpdateOrderRequest;
use App\Http\Requests\Orders\UploadOrderDocumentRequest;
use App\Http\Requests\Orders\WithdrawOrderRequest;
use App\Http\Resources\OrderDetailResource;
use App\Http\Resources\OrderResource;
use App\Models\Assignment;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\OrderGroupStudent;
use App\Models\OrderSection;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Orders\OrderApprovalService;
use App\Services\Orders\OrderDocumentService;
use App\Services\Orders\OrderService;
use App\Services\Orders\OrderValidationService;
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
            ->with(['periods', 'author', 'practiceType', 'faculty', 'department', 'approvals.user'])
            ->withMin('sections as period_starts_on', 'starts_on')
            ->withMax('sections as period_ends_on', 'ends_on')
            ->withCount([
                'sections',
                'groups as groups_count',
                'assignments as assignments_total_count',
                'assignments as assignments_count' => $this->assignmentsCountScope($user),
            ])
            ->selectSub(
                OrderGroupStudent::query()
                    ->selectRaw('count(*)')
                    ->whereIn(
                        'order_group_id',
                        OrderGroup::query()
                            ->select('id')
                            ->whereIn(
                                'order_section_id',
                                OrderSection::query()
                                    ->select('id')
                                    ->whereColumn('order_sections.order_id', 'orders.id'),
                            ),
                    ),
                'students_count',
            );

        DataScope::applyToOrders($query, $user);

        $search = $request->string('q')->toString();
        $pattern = SearchTerm::pattern($search);
        if ($pattern !== null) {
            $query->where(function (Builder $searchQuery) use ($pattern): void {
                $searchQuery->where('number', 'like', $pattern)
                    ->orWhere('title', 'like', $pattern);
            });
        }

        $type = $request->string('filter.type')->toString();
        if ($type !== '') {
            $query->where('type', $type);
        }

        $status = $request->string('filter.status')->toString();
        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($request->boolean('filter.pending_me')) {
            if (! $user->can('orders.approve')) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('status', [OrderStatus::OnApproval->value, OrderStatus::Approved->value])
                    ->whereHas('approvals', function (Builder $approval) use ($user): void {
                        $approval->where('decision', 'pending')
                            ->where('user_id', $user->id)
                            ->whereRaw('round = (select max(oa.round) from order_approvals oa where oa.order_id = order_approvals.order_id)');
                    });
            }
        }

        $facultyId = $request->integer('filter.faculty_id');
        if ($facultyId > 0) {
            $query->where('faculty_id', $facultyId);
        }

        $departmentId = $request->integer('filter.department_id');
        if ($departmentId > 0) {
            $query->where('department_id', $departmentId);
        }

        $academicYear = $request->string('filter.academic_year')->toString();
        if ($academicYear !== '') {
            $query->where('academic_year', $academicYear);
        }

        $periodFrom = $request->string('filter.period_from')->toString();
        $periodTo = $request->string('filter.period_to')->toString();
        if ($periodFrom !== '' || $periodTo !== '') {
            $query->whereHas('sections', function (Builder $section) use ($periodFrom, $periodTo): void {
                if ($periodFrom !== '') {
                    $section->where('ends_on', '>=', $periodFrom);
                }

                if ($periodTo !== '') {
                    $section->where('starts_on', '<=', $periodTo);
                }
            });
        }

        $sort = $request->string('sort')->toString();
        $column = ltrim($sort, '-');

        if (in_array($column, ['registered_at', 'created_at'], true)) {
            $query->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc')
                ->orderByDesc('id');
        } else {
            $query->orderByDesc('created_at')
                ->orderByDesc('id');
        }

        $orders = $query->paginate($this->perPage($request));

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

    private function detail(Order $order, User $user): OrderDetailResource
    {
        $order->load([
            'periods',
            'practiceType',
            'faculty',
            'department',
            'author',
            'approvals.user',
            'approvals.actedBy',
            'sections.groups.group.program',
            'sections.groups.students.student',
            'sections.groups.students.institution',
            'sections.groups.students.tutor',
        ])->loadCount([
            'assignments as assignments_total_count',
            'assignments as assignments_count' => $this->assignmentsCountScope($user),
            'sections',
            'groups as groups_count',
        ]);

        $order->setAttribute('students_count', $order->sections->sum(
            fn (OrderSection $section): int => $section->groups->sum(
                fn (OrderGroup $group): int => $group->students->count(),
            ),
        ));

        return new OrderDetailResource($order);
    }

    public function store(StoreOrderRequest $request, OrderService $service): JsonResponse
    {
        $this->authorize('create', Order::class);

        /** @var User $user */
        $user = $request->user();

        $order = $service->create($request->validated(), $user);

        return $this->detail($order, $user)
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Request $request, Order $order): OrderDetailResource
    {
        $this->authorize('view', $order);

        /** @var User $user */
        $user = $request->user();

        return $this->detail($order, $user);
    }

    public function update(
        UpdateOrderRequest $request,
        Order $order,
        OrderService $service,
    ): OrderDetailResource {
        /** @var User $user */
        $user = $request->user();

        $order = $service->update($order, $request->validated(), $user);

        return $this->detail($order, $user);
    }

    public function submit(
        SubmitOrderRequest $request,
        Order $order,
        OrderApprovalService $approval,
    ): OrderDetailResource {
        /** @var User $user */
        $user = $request->user();

        return $this->detail($approval->submit($order, $user), $user);
    }

    public function approve(
        ApproveOrderRequest $request,
        Order $order,
        OrderApprovalService $approval,
    ): OrderDetailResource {
        /** @var User $user */
        $user = $request->user();

        return $this->detail($approval->approve(
            $order,
            $user,
            $request->filled('comment') ? (string) $request->validated('comment') : null,
        ), $user);
    }

    public function returnToDraft(
        ReturnOrderRequest $request,
        Order $order,
        OrderApprovalService $approval,
    ): OrderDetailResource {
        /** @var User $user */
        $user = $request->user();

        return $this->detail($approval->returnToDraft(
            $order,
            $user,
            (string) $request->validated('comment'),
        ), $user);
    }

    public function withdraw(
        WithdrawOrderRequest $request,
        Order $order,
        OrderApprovalService $approval,
    ): OrderDetailResource {
        /** @var User $user */
        $user = $request->user();

        return $this->detail($approval->withdraw($order, $user), $user);
    }

    public function reopen(
        ReopenOrderRequest $request,
        Order $order,
        OrderApprovalService $approval,
    ): OrderDetailResource {
        /** @var User $user */
        $user = $request->user();

        return $this->detail($approval->reopen(
            $order,
            $user,
            (string) $request->validated('reason'),
        ), $user);
    }

    public function revertSign(
        RevertSignOrderRequest $request,
        Order $order,
        OrderApprovalService $approval,
    ): OrderDetailResource {
        /** @var User $user */
        $user = $request->user();

        return $this->detail($approval->revertSign($order, $user), $user);
    }

    public function sign(
        SignOrderRequest $request,
        Order $order,
        OrderApprovalService $approval,
        OrderDocumentService $documents,
    ): OrderDetailResource {
        /** @var User $user */
        $user = $request->user();

        $order = $approval->sign($order, $user, [
            'number' => (string) $request->validated('number'),
            'registered_at' => (string) $request->validated('registered_at'),
        ]);
        $documents->queue($order, $user);

        return $this->detail($order, $user);
    }

    public function destroy(Request $request, Order $order, OrderService $service): Response
    {
        $this->authorize('delete', $order);

        /** @var User $user */
        $user = $request->user();

        $service->delete($order, $user);

        return response()->noContent();
    }

    public function warnings(Order $order, OrderValidationService $validation): JsonResponse
    {
        $this->authorize('view', $order);

        return response()->json([
            'data' => [
                'warnings' => $validation->warnings($order),
            ],
        ]);
    }

    public function generate(
        Request $request,
        Order $order,
        OrderValidationService $validation,
        OrderDocumentService $documents,
    ): JsonResponse {
        $this->authorize('view', $order);

        $validation->assertCanGenerate($order);

        /** @var User $user */
        $user = $request->user();

        $documents->queue($order, $user);

        return response()->json([
            'data' => [
                'status' => OrderDocumentStatus::Queued->value,
            ],
        ], Response::HTTP_ACCEPTED);
    }

    public function uploadDocument(
        UploadOrderDocumentRequest $request,
        Order $order,
        OrderService $service,
    ): OrderDetailResource {
        // The request validates `file` as required; the guard only narrows the
        // type for the service call.
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, Response::HTTP_UNPROCESSABLE_ENTITY);

        /** @var User $user */
        $user = $request->user();

        return $this->detail($service->uploadDocument($order, $file, $user), $user);
    }

    public function downloadDocument(
        Request $request,
        Order $order,
        AuditLogger $audit,
    ): StreamedResponse {
        $this->authorize('view', $order);

        abort_if($order->document_path === null, Response::HTTP_NOT_FOUND);
        abort_unless(Storage::disk('local')->exists($order->document_path), Response::HTTP_NOT_FOUND);

        $audit->log($request->user(), 'order.document_downloaded', $order, [], ['format' => 'scan']);

        return Storage::disk('local')->download($order->document_path);
    }

    public function previewPdf(
        Request $request,
        Order $order,
        AuditLogger $audit,
    ): StreamedResponse {
        $this->authorize('view', $order);

        abort_if($order->generated_pdf_path === null, Response::HTTP_NOT_FOUND);
        abort_unless(Storage::disk('local')->exists($order->generated_pdf_path), Response::HTTP_NOT_FOUND);

        $audit->log($request->user(), 'order.document_previewed', $order, [], ['format' => 'pdf']);

        return Storage::disk('local')->response($order->generated_pdf_path, 'order-'.$order->id.'.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }

    public function download(
        Request $request,
        Order $order,
        string $format,
        AuditLogger $audit,
    ): StreamedResponse {
        $this->authorize('view', $order);

        $path = match ($format) {
            'docx' => $order->generated_docx_path,
            'pdf' => $order->generated_pdf_path,
            'scan' => $order->document_path,
            default => abort(Response::HTTP_NOT_FOUND),
        };

        abort_if($path === null, Response::HTTP_NOT_FOUND);
        abort_unless(Storage::disk('local')->exists($path), Response::HTTP_NOT_FOUND);

        $audit->log($request->user(), 'order.document_downloaded', $order, [], ['format' => $format]);

        return Storage::disk('local')->download($path);
    }
}
