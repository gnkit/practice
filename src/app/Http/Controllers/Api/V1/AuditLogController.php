<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ResolvesPerPage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Audit\AuditLogIndexRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\AuditLogger;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController extends Controller
{
    use ResolvesPerPage;

    public function index(
        AuditLogIndexRequest $request,
        AuditLogService $service,
        AuditLogger $audit,
    ): AnonymousResourceCollection {
        $this->authorize('viewAny', AuditLog::class);

        $filters = $request->filters();
        $logs = $service->paginate($filters, $this->perPage($request, 20, 100));

        /** @var User $actor */
        $actor = $request->user();

        $audit->log($actor, 'audit.viewed', $actor, [], [
            'filter' => $service->appliedFilters($filters),
        ]);

        return AuditLogResource::collection($logs);
    }
}
