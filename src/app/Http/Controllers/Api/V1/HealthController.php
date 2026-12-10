<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Ops\HealthService;
use Illuminate\Http\JsonResponse;

final class HealthController extends Controller
{
    public function __invoke(HealthService $health): JsonResponse
    {
        $result = $health->check();

        return response()->json([
            'status' => $result['status'],
            'service' => 'practice-api',
            'checks' => $result['checks'],
            'time' => now()->toIso8601String(),
        ], $result['status'] === 'error' ? 503 : 200);
    }
}
