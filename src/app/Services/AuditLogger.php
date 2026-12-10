<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Append-only trail for sensitive actions. Writes are never updated; the only
 * deletion path is the explicit `audit:prune` retention command.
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
        $requestId = $request?->attributes->get('request_id') ?? Context::get('request_id');

        return AuditLog::query()->create([
            'user_id' => $actor?->id,
            'action' => $action,
            'entity_type' => $entityType ?? 'system',
            'entity_id' => $entityId,
            'before' => $before === [] ? null : $this->maskIin($before),
            'after' => $after === [] ? null : $this->maskIin($after),
            'ip' => $request?->ip(),
            'user_agent' => Str::limit((string) $request?->userAgent(), 255, ''),
            'request_id' => is_string($requestId) ? $requestId : null,
        ]);
    }

    /**
     * Audit payloads may carry an IIN from a form, a login attempt or an
     * import. Store only the last four digits; other fields (comments, report
     * paths, names) stay untouched.
     *
     * @param  array<string|int, mixed>  $values
     * @return array<string|int, mixed>
     */
    private function maskIin(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = $this->maskIin($value);

                continue;
            }

            if (! is_string($key) || mb_strtolower($key) !== 'iin') {
                continue;
            }

            if (! is_string($value) && ! is_int($value)) {
                continue;
            }

            $iin = (string) $value;

            if (preg_match('/^\d{12}$/', $iin) === 1) {
                $values[$key] = '********'.substr($iin, -4);
            }
        }

        return $values;
    }
}
