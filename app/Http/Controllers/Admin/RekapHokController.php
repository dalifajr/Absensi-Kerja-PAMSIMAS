<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProjectSetting;
use App\Services\ProjectMetricsService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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

    public function exportCsv(Request $request, ProjectMetricsService $metricsService): StreamedResponse
    {
        [$startDate, $endDate] = $this->resolveDateRange($request);
        $rekap = $metricsService->getHokRecap($startDate, $endDate);
        $filename = "rekap-hok-{$rekap['start_date']}-sd-{$rekap['end_date']}.csv";

        return response()->streamDownload(function () use ($rekap) {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM agar Excel Indonesia membaca rapi
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'No',
                'Nama Petugas',
                'Jabatan',
                'Status',
                'Tarif HOK Aktif (Rp)',
                'Jumlah Hari Hadir (HOK)',
                'Total Kegiatan',
                'Estimasi Upah Dibayarkan (Rp)',
            ]);

            foreach ($rekap['rows'] as $i => $row) {
                fputcsv($out, [
                    $i + 1,
                    $row['petugas']->nama,
                    $row['petugas']->jabatan ?? '-',
                    $row['petugas']->is_active ? 'Aktif' : 'Nonaktif',
                    $row['tarif_aktif'],
                    $row['jumlah_hok'],
                    $row['jumlah_kegiatan'],
                    $row['estimasi_upah'],
                ]);
            }

            fputcsv($out, [
                '',
                'TOTAL KESELURUHAN',
                '',
                '',
                '',
                $rekap['grand_total_hok'],
                $rekap['grand_total_kegiatan'],
                $rekap['grand_total_upah'],
            ]);

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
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
