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
        [$startDate, $endDate] = $this->resolveDateRange($request);
        $rekap = $metricsService->getHokRecap($startDate, $endDate);

        return view('admin.rekap-hok.index', [
            'setting' => ProjectSetting::current(),
            'rekap' => $rekap,
        ]);
    }

    public function exportPdf(
        Request $request,
        ProjectMetricsService $metricsService,
        RekapPdfService $pdfService
    ): Response {
        [$startDate, $endDate] = $this->resolveDateRange($request);
        $setting = ProjectSetting::current();
        $rekap = $metricsService->getHokRecap($startDate, $endDate);
        $metrics = $metricsService->getDashboardMetrics();

        $pdfBinary = $pdfService->renderRekapPdf($setting, $rekap, true, $metrics);
        $filename = "rekap-absensi-hok-{$rekap['start_date']}-sd-{$rekap['end_date']}.pdf";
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
        $preset = (string) $request->query('preset', '');

        if ($preset === 'minggu') {
            return [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()];
        }

        if ($preset === 'semua') {
            $setting = ProjectSetting::current();
            $start = $setting->tanggal_mulai?->toDateString() ?? '2026-01-01';

            return [$start, now()->endOfMonth()->toDateString()];
        }

        $start = $request->query('start_date') ?: now()->startOfMonth()->toDateString();
        $end = $request->query('end_date') ?: now()->endOfMonth()->toDateString();

        return [$start, $end];
    }
}
