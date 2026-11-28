<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbsensiKegiatan;
use App\Services\ProjectMetricsService;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(ProjectMetricsService $metricsService): View
    {
        $metrics = $metricsService->getDashboardMetrics();
        $rekapBulanIni = $metricsService->getHokRecap(
            now()->startOfMonth()->toDateString(),
            now()->endOfMonth()->toDateString()
        );
        $rekapTotal = $metricsService->getHokRecap('2020-01-01', now()->addYear()->toDateString());

        $recentActivities = AbsensiKegiatan::query()
            ->with(['penerimaBantuan:id,nama', 'petugas:id,nama'])
            ->withCount('fotoKegiatan')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        return view('admin.dashboard', [
            'metrics' => $metrics,
            'rekapBulanIni' => $rekapBulanIni,
            'rekapTotal' => $rekapTotal,
            'recentActivities' => $recentActivities,
        ]);
    }
}
