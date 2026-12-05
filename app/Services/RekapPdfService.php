<?php

namespace App\Services;

use App\Models\AbsensiKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\ProjectSetting;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;

class RekapPdfService
{
    /**
     * Render PDF resmi Rekap Absensi & Rincian Kegiatan per Tanggal (A4 Landscape).
     *
     * @param  array<string, mixed>  $rekap
     * @param  array<string, mixed>|null  $metrics
     * @param  array<string, mixed>|null  $hokBudget
     */
    public function renderRekapPdf(
        ProjectSetting $setting,
        array $rekap,
        bool $includeFinancial = true,
        ?array $metrics = null,
        ?array $hokBudget = null
    ): string {
        $generatedAt = now();

        $html = view('pdf.rekap-absensi', [
            'setting' => $setting,
            'rekap' => $rekap,
            'metrics' => $metrics,
            'hokBudget' => $includeFinancial ? $hokBudget : null,
            'includeFinancial' => $includeFinancial,
            'generatedAt' => $generatedAt,
        ])->render();

        $footerLeft = sprintf(
            '%s — Desa %s | Dicetak %s WIB',
            $setting->nama_proyek,
            $setting->desa_default,
            $generatedAt->format('d/m/Y H:i')
        );

        return $this->renderHtmlToPdf($html, $footerLeft, 'landscape');
    }

    /**
     * Susun ringkasan statistik matriks 6 tahapan SR untuk PDF Progres Penerima.
     *
     * @param  Collection<int, PenerimaBantuan>  $rows
     * @return array<string, mixed>
     */
    public function buildProgresPenerimaSummary(Collection $rows): array
    {
        $totalRows = $rows->count();
        $selesai = 0;
        $progres = 0;
        $belum = 0;
        $totalTahapDone = 0;
        $totalFoto = 0;
        $stageCounts = array_fill_keys(AbsensiKegiatan::TAHAP_SR, 0);

        foreach ($rows as $item) {
            if ($item->status === PenerimaBantuan::STATUS_SELESAI) {
                $selesai++;
            } elseif ($item->status === PenerimaBantuan::STATUS_PROGRES) {
                $progres++;
            } else {
                $belum++;
            }

            $prog = $item->srProgress();
            $totalTahapDone += $prog['completed_count'];
            foreach ($prog['completed'] as $stage) {
                if (isset($stageCounts[$stage])) {
                    $stageCounts[$stage]++;
                }
            }
            $totalFoto += $item->absensiKegiatan->sum(fn ($k) => $k->fotoKegiatan->count());
        }

        $totalTahapTarget = $totalRows * count(AbsensiKegiatan::TAHAP_SR);

        return [
            'total_rows' => $totalRows,
            'selesai' => $selesai,
            'progres' => $progres,
            'belum' => $belum,
            'total_tahap_done' => $totalTahapDone,
            'total_tahap_target' => $totalTahapTarget,
            'avg_percent' => $totalTahapTarget > 0 ? (int) round(($totalTahapDone / $totalTahapTarget) * 100) : 0,
            'total_foto' => $totalFoto,
            'stage_counts' => $stageCounts,
        ];
    }

    /**
     * Render PDF resmi Laporan Matriks Progres 6 Tahapan Penerima Manfaat SR (A4 Landscape).
     *
     * @param  Collection<int, PenerimaBantuan>  $penerimaList
     * @param  array<string, mixed>  $summary
     */
    public function renderProgresPenerimaPdf(
        ProjectSetting $setting,
        Collection $penerimaList,
        array $summary,
        ?string $filterLabel = null
    ): string {
        $generatedAt = now();

        $html = view('pdf.progres-penerima', [
            'setting' => $setting,
            'penerimaList' => $penerimaList,
            'summary' => $summary,
            'filterLabel' => $filterLabel,
            'tahapSr' => AbsensiKegiatan::TAHAP_SR,
            'generatedAt' => $generatedAt,
        ])->render();

        $footerLeft = sprintf(
            'Laporan Progres SR — %s (Desa %s) | Dicetak %s WIB',
            $setting->nama_proyek,
            $setting->desa_default,
            $generatedAt->format('d/m/Y H:i')
        );

        return $this->renderHtmlToPdf($html, $footerLeft, 'landscape');
    }

    private function renderHtmlToPdf(string $html, string $footerLeft, string $orientation = 'landscape'): string
    {
        @set_time_limit(180);
        @ini_set('memory_limit', '256M');

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $width = $canvas->get_width();
        $height = $canvas->get_height();
        $footerY = $height - 23;

        if (method_exists($canvas, 'page_line')) {
            $canvas->page_line(36, $footerY - 5, $width - 36, $footerY - 5, [0.78, 0.84, 0.93], 0.7);
        }

        if (method_exists($canvas, 'page_text')) {
            $canvas->page_text(36, $footerY, $footerLeft, $font, 7.3, [0.37, 0.39, 0.42]);
            $canvas->page_text($width - 112, $footerY, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', $font, 7.3, [0.37, 0.39, 0.42]);
        }

        return $dompdf->output();
    }
}
