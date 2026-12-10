<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a reference row under a row lock and repeats the child checks inside
 * the transaction, so a concurrent create cannot be lost to a stale 409 guard.
 */
final class ReferenceDeletion
{
    /**
     * @param  array<string, mixed>  $before
     * @param  callable(Model): bool  $canDelete
     */
    public static function run(
        Model $model,
        ?User $actor,
        AuditLogger $audit,
        string $action,
        array $before,
        callable $canDelete,
    ): bool {
        return DB::transaction(function () use ($model, $actor, $audit, $action, $before, $canDelete): bool {
            /** @var Model $locked */
            $locked = $model->newQuery()->whereKey($model->getKey())->lockForUpdate()->firstOrFail();

            if (! $canDelete($locked)) {
                return false;
            }

            $locked->delete();
            $audit->log($actor, $action, $locked, $before, []);

            return true;
        });
    }
}
