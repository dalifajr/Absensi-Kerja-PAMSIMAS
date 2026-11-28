<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Models\ProjectSetting;
use App\Services\ProjectMetricsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RekapPetugasController extends Controller
{
    public function index(Request $request, ProjectMetricsService $metricsService): View
    {
        $start = $request->query('start_date') ?: now()->startOfMonth()->toDateString();
        $end = $request->query('end_date') ?: now()->endOfMonth()->toDateString();

        $rekap = $metricsService->getHokRecap($start, $end);

        return view('petugas.rekap.index', [
            'setting' => ProjectSetting::current(),
            'rekap' => $rekap,
        ]);
    }
}
