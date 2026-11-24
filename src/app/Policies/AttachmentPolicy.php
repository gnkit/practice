<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;

class AttachmentPolicy
{
    public function download(User $user, Attachment $attachment): bool
    {
        $diary = $attachment->week?->diary;

        if ($diary === null) {
            return false;
        }

        return $user->can('view', $diary);
    }
}
