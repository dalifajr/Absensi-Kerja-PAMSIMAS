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
        [$startDate, $endDate] = $this->resolveDateRange($request, $metricsService);
        $jenis = $this->resolveJenis($request);
        $rekap = $metricsService->getHokRecap($startDate, $endDate, $jenis);
        $hokBudget = $metricsService->getHokBudgetSummary();

        return view('admin.rekap-hok.index', [
            'setting' => ProjectSetting::current(),
            'rekap' => $rekap,
            'hokBudget' => $hokBudget,
        ]);
    }

    public function exportPdf(
        Request $request,
        ProjectMetricsService $metricsService,
        RekapPdfService $pdfService
    ): Response {
        [$startDate, $endDate] = $this->resolveDateRange($request, $metricsService);
        $jenis = $this->resolveJenis($request);
        $setting = ProjectSetting::current();
        $rekap = $metricsService->getHokRecap($startDate, $endDate, $jenis);
        $metrics = $metricsService->getDashboardMetrics();
        $hokBudget = $metricsService->getHokBudgetSummary($metrics);

        $pdfBinary = $pdfService->renderRekapPdf($setting, $rekap, true, $metrics, $hokBudget);
        $suffix = $jenis !== 'semua' ? "-{$jenis}" : '';
        $filename = "rekap-absensi-hok{$suffix}-{$rekap['start_date']}-sd-{$rekap['end_date']}.pdf";
        $disposition = $request->query('mode') === 'preview' ? 'inline' : 'attachment';

        return response($pdfBinary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveDateRange(Request $request, ProjectMetricsService $metricsService): array
    {
        $preset = (string) $request->query('preset', '');

        if ($preset === 'minggu') {
            return [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()];
        }

        if ($preset === 'semua') {
            return $metricsService->resolveAllPeriodRange();
        }

        $start = $request->query('start_date') ?: now()->startOfMonth()->toDateString();
        $end = $request->query('end_date') ?: now()->endOfMonth()->toDateString();

        return [$start, $end];
    }

    private function resolveJenis(Request $request): string
    {
        $jenis = (string) $request->query('jenis', 'semua');

        return in_array($jenis, ['semua', 'sr', 'pipa'], true) ? $jenis : 'semua';
    }
}
