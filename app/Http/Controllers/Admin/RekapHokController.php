<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProjectSetting;
use App\Services\ProjectMetricsService;
use App\Services\RekapPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class RekapHokController extends Controller
{
    public function index(Request $request, ProjectMetricsService $metricsService): View
    {
        $range = $metricsService->resolveRecapDateRange(
            $request->query('preset'),
            $request->query('start_date'),
            $request->query('end_date')
        );
        $jenis = $this->resolveJenis($request);
        $rekap = $metricsService->getHokRecap($range['start_date'], $range['end_date'], $jenis);
        $hokBudget = $metricsService->getHokBudgetSummary();

        return view('admin.rekap-hok.index', [
            'setting' => ProjectSetting::current(),
            'rekap' => $rekap,
            'hokBudget' => $hokBudget,
            'activePreset' => $range['active_preset'],
        ]);
    }

    public function exportPdf(
        Request $request,
        ProjectMetricsService $metricsService,
        RekapPdfService $pdfService
    ): Response {
        $range = $metricsService->resolveRecapDateRange(
            $request->query('preset'),
            $request->query('start_date'),
            $request->query('end_date')
        );
        $jenis = $this->resolveJenis($request);
        $setting = ProjectSetting::current();
        $rekap = $metricsService->getHokRecap($range['start_date'], $range['end_date'], $jenis);
        $metrics = $metricsService->getDashboardMetrics();
        $hokBudget = $metricsService->getHokBudgetSummary($metrics);

        $pdfBinary = $pdfService->renderRekapPdf($setting, $rekap, true, $metrics, $hokBudget);
        $suffix = $jenis !== 'semua' ? "-{$jenis}" : '';
        $filename = "rekap-absensi-hok{$suffix}-{$rekap['start_date']}-sd-{$rekap['end_date']}.pdf";
        $disposition = $request->query('mode') === 'preview' ? 'inline' : 'attachment';

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'Content-Length' => (string) strlen($pdfBinary),
        ]);
    }

    private function resolveJenis(Request $request): string
    {
        $jenis = (string) $request->query('jenis', 'semua');

        return in_array($jenis, ['semua', 'sr', 'pipa'], true) ? $jenis : 'semua';
    }
}
