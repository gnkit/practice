<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\DashboardResource;
use App\Models\User;
use App\Services\Dashboard\DashboardService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $service): DashboardResource
    {
        /** @var User $user */
        $user = $request->user();

        // No new permission: every authenticated account sees its own card.
        // The service still applies the existing module permissions/scope.
        return new DashboardResource($service->for($user));
    }
}
