<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ImportBatch;
use App\Models\User;

class ImportBatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.import');
    }

    public function view(User $user, ImportBatch $batch): bool
    {
        return $user->can('users.import')
            && ($user->can('users.view_all') || $batch->created_by === $user->id);
    }

    public function commit(User $user, ImportBatch $batch): bool
    {
        return $this->view($user, $batch);
    }
}
