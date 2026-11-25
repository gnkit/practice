<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Reports;

use App\Services\Reports\ReportFilterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportFilterController extends ReportController
{
    public function index(Request $request, ReportFilterService $service): JsonResponse
    {
        $user = $this->reporter($request, 'viewReports');

        return response()->json([
            'data' => $service->options($user),
        ]);
    }
}
