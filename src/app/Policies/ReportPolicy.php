<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Report screens are capability-gated, not model-gated: a report is a derived
 * view over diaries. Gates are registered in AppServiceProvider.
 */
class ReportPolicy
{
    public function view(User $user): bool
    {
        return $user->can('reports.view');
    }

    public function export(User $user): bool
    {
        return $user->can('reports.view')
            && $user->can('reports.export');
    }
}
