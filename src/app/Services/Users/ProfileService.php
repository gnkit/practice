<?php

declare(strict_types=1);

namespace App\Services\Users;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Own-profile writes: one transaction for the update and its audit row.
 */
final class ProfileService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): User
    {
        $before = $user->only(['email']);

        DB::transaction(function () use ($user, $data, $before): void {
            $user->forceFill($data)->save();

            $this->audit->log($user, 'user.profile_updated', $user, $before, $user->only(['email']));
        });

        return $user->refresh();
    }
}
