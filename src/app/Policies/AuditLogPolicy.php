<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class AuditLogPolicy
{
    /**
     * Reading the audit trail is an administrator-only capability: the
     * permission is restricted to the admin role in the catalog and the active
     * role check keeps a manually inserted grant from opening the journal for
     * any other role.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('audit.view') && $user->activeRole() === 'admin';
    }
}
