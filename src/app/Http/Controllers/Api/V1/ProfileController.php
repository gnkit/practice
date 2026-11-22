<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogger;

class ProfileController extends Controller
{
    public function update(UpdateProfileRequest $request, AuditLogger $audit): UserResource
    {
        /** @var User $user */
        $user = $request->user();

        $before = $user->only(['email', 'phone']);
        $user->forceFill($request->validated())->save();

        $audit->log($user, 'user.profile_updated', $user, $before, $user->only(['email', 'phone']));

        return new UserResource($user->refresh()->load('roles'));
    }
}
