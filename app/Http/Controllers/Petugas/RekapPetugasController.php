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
        [$start, $end] = $this->resolveDateRange($request, $metricsService);
        $jenis = $this->resolveJenis($request);
        $rekap = $metricsService->getHokRecap($start, $end, $jenis);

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
        [$start, $end] = $this->resolveDateRange($request, $metricsService);
        $jenis = $this->resolveJenis($request);
        $setting = ProjectSetting::current();
        $rekap = $metricsService->getHokRecap($start, $end, $jenis);
        $metrics = $metricsService->getDashboardMetrics();

        $pdfBinary = $pdfService->renderRekapPdf($setting, $rekap, false, $metrics, null);
        $suffix = $jenis !== 'semua' ? "-{$jenis}" : '';
        $filename = "rekap-absensi-petugas{$suffix}-{$rekap['start_date']}-sd-{$rekap['end_date']}.pdf";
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
