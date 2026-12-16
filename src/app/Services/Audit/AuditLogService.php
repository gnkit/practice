<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Support\SearchTerm;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class AuditLogService
{
    /** Calendar dates are interpreted in the application timezone. */
    public const TIMEZONE = 'Asia/Almaty';

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $query = AuditLog::query()->with(['user:id,last_name,first_name,middle_name,email']);

        $this->applyFilters($query, $filters);

        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Only non-empty validated filters are recorded in `audit.viewed`.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function appliedFilters(array $filters): array
    {
        return array_filter(
            $filters,
            static fn (mixed $value): bool => $value !== null && $value !== '',
        );
    }

    /**
     * @param  Builder<AuditLog>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $action = is_string($filters['action'] ?? null) ? $filters['action'] : '';
        $pattern = SearchTerm::pattern($action);

        if ($pattern !== null) {
            $query->where('action', 'like', $pattern);
        }

        $entityType = is_string($filters['entity_type'] ?? null) ? $filters['entity_type'] : '';
        if ($entityType !== '') {
            $query->where('entity_type', $entityType);
        }

        $entityId = is_numeric($filters['entity_id'] ?? null) ? (int) $filters['entity_id'] : 0;
        if ($entityId > 0) {
            $query->where('entity_id', $entityId);
        }

        $userId = is_numeric($filters['user_id'] ?? null) ? (int) $filters['user_id'] : 0;
        if ($userId > 0) {
            $query->where('user_id', $userId);
        }

        $requestId = is_string($filters['request_id'] ?? null) ? $filters['request_id'] : '';
        if ($requestId !== '') {
            $query->where('request_id', $requestId);
        }

        $dateFrom = is_string($filters['date_from'] ?? null) ? $filters['date_from'] : '';
        if ($dateFrom !== '') {
            $query->where(
                'created_at',
                '>=',
                CarbonImmutable::parse($dateFrom, self::TIMEZONE)->startOfDay(),
            );
        }

        $dateTo = is_string($filters['date_to'] ?? null) ? $filters['date_to'] : '';
        if ($dateTo !== '') {
            $query->where(
                'created_at',
                '<=',
                CarbonImmutable::parse($dateTo, self::TIMEZONE)->endOfDay(),
            );
        }
    }
}
