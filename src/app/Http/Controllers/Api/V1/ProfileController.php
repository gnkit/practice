<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Http\Resources\AuthUserResource;
use App\Models\User;
use App\Services\Users\ProfileService;

class ProfileController extends Controller
{
    public function update(UpdateProfileRequest $request, ProfileService $service): AuthUserResource
    {
        /** @var User $user */
        $user = $request->user();

        return new AuthUserResource($service->update($user, $request->validated()));
    }
}
