<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\AuthUserResource;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function update(UpdateProfileRequest $request, AuditLogger $audit): AuthUserResource
    {
        /** @var User $user */
        $user = $request->user();

        $before = $user->only(['email']);

        DB::transaction(function () use ($user, $request, $audit, $before): void {
            $user->forceFill($request->validated())->save();

            $audit->log($user, 'user.profile_updated', $user, $before, $user->only(['email']));
        });

        return new AuthUserResource($user->refresh());
    }
}
