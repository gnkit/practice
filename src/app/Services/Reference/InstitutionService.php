<?php

declare(strict_types=1);

namespace App\Services\Reference;

use App\Exceptions\ReferenceInUseException;
use App\Models\Institution;
use App\Models\OrderGroupStudent;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Institution deletion owns the row lock and the two child checks; the
 * controller only renders 204 or the domain 409.
 */
final class InstitutionService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function delete(Institution $institution, User $actor): void
    {
        $conflict = DB::transaction(function () use ($institution, $actor): ?string {
            /** @var Institution $locked */
            $locked = Institution::query()
                ->whereKey($institution->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->assignments()->exists()) {
                return 'in_use';
            }

            if (User::query()->where('institution_id', $locked->id)->exists()) {
                return 'has_users';
            }

            if (OrderGroupStudent::query()->where('institution_id', $locked->id)->exists()) {
                return 'in_use';
            }

            $before = [
                'name' => $locked->name,
                'bin' => $locked->bin,
            ];

            $locked->delete();
            $this->audit->log($actor, 'institution.deleted', $locked, $before, []);

            return null;
        });

        if ($conflict === 'in_use') {
            throw new ReferenceInUseException(
                'reference_in_use',
                __('messages.reference.institution_in_use'),
            );
        }

        if ($conflict === 'has_users') {
            throw new ReferenceInUseException(
                'reference_in_use',
                __('messages.reference.institution_has_users'),
            );
        }
    }
}
