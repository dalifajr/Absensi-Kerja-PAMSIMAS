<?php

namespace App\Http\Controllers;

use App\Services\ProjectMetricsService;
use Illuminate\View\View;

class PublicDashboardController extends Controller
{
    public function index(ProjectMetricsService $metricsService): View
    {
        $metrics = $metricsService->getDashboardMetrics();

        return view('public.dashboard', [
            'metrics' => $metrics,
        ]);
    }
}
