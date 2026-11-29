<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Models\ProjectSetting;
use App\Services\ProjectMetricsService;
use App\Services\RekapPdfService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class RekapPetugasController extends Controller
{
    public function index(Request $request, ProjectMetricsService $metricsService): View
    {
        [$start, $end] = $this->resolveDateRange($request);
        $rekap = $metricsService->getHokRecap($start, $end);

        return view('petugas.rekap.index', [
            'setting' => ProjectSetting::current(),
            'rekap' => $rekap,
        ]);
    }

    public function exportPdf(
        Request $request,
        ProjectMetricsService $metricsService,
        RekapPdfService $pdfService
    ): Response {
        [$start, $end] = $this->resolveDateRange($request);
        $setting = ProjectSetting::current();
        $rekap = $metricsService->getHokRecap($start, $end);
        $metrics = $metricsService->getDashboardMetrics();

        $pdfBinary = $pdfService->renderRekapPdf($setting, $rekap, false, $metrics);
        $filename = "rekap-absensi-petugas-{$rekap['start_date']}-sd-{$rekap['end_date']}.pdf";
        $disposition = $request->query('mode') === 'preview' ? 'inline' : 'attachment';

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveDateRange(Request $request): array
    {
        $start = $request->query('start_date') ?: now()->startOfMonth()->toDateString();
        $end = $request->query('end_date') ?: now()->endOfMonth()->toDateString();

        return [$start, $end];
    }
}
