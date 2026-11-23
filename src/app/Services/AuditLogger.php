<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Append-only trail for sensitive actions. Writes are never updated or
 * deleted from the application code.
 */
final class AuditLogger
{
    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function log(
        ?User $actor,
        string $action,
        Model $entity,
        array $before = [],
        array $after = [],
    ): AuditLog {
        return $this->record($actor, $action, $entity::class, $entity->getKey(), $before, $after);
    }

    /**
     * For events without a persisted entity, e.g. a failed login attempt.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function record(
        ?User $actor,
        string $action,
        ?string $entityType,
        int|string|null $entityId,
        array $before = [],
        array $after = [],
    ): AuditLog {
        $request = request();

        return AuditLog::query()->create([
            'user_id' => $actor?->id,
            'action' => $action,
            'entity_type' => $entityType ?? 'system',
            'entity_id' => $entityId,
            'before' => $before === [] ? null : $before,
            'after' => $after === [] ? null : $after,
            'ip' => $request?->ip(),
            'user_agent' => Str::limit((string) $request?->userAgent(), 255, ''),
        ]);
    }
}
