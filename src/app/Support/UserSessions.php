<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Terminates every existing session of a user.
 *
 * A blocked account or a changed role set must not keep an authenticated SPA
 * session or API token alive, so both the session rows and Sanctum tokens are
 * removed together.
 */
final class UserSessions
{
    public static function revoke(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->tokens()->delete();
    }
}
