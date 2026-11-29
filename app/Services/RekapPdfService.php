<?php

namespace App\Services;

use App\Models\ProjectSetting;
use Dompdf\Dompdf;
use Dompdf\Options;

class RekapPdfService
{
    /**
     * Render PDF resmi Rekap Absensi & Rincian Kegiatan per Tanggal (A4 Landscape).
     *
     * @param  array<string, mixed>  $rekap
     */
    public function renderRekapPdf(ProjectSetting $setting, array $rekap, bool $includeFinancial = true): string
    {
        $html = view('pdf.rekap-absensi', [
            'setting' => $setting,
            'rekap' => $rekap,
            'includeFinancial' => $includeFinancial,
            'generatedAt' => now(),
        ])->render();

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return $dompdf->output();
    }
}
