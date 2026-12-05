<?php

namespace App\Services;

use App\Models\AbsensiKegiatan;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\ProjectSetting;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Throwable;

class RekapPdfService
{
    public function __construct(
        private readonly PdfMergerService $pdfMerger = new PdfMergerService()
    ) {}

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

        $dompdf = $this->renderDompdfInstance($html, 'landscape', false);
        $this->stampFooter($dompdf, $footerLeft, 0, $dompdf->getCanvas()->get_page_count());

        return $dompdf->output();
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
     * Susun ringkasan statistik pekerjaan Jalur Pipa untuk PDF Progres.
     *
     * @param  Collection<int, AbsensiKegiatan>  $pipaSessions
     * @param  array<int, float>|null  $cappedMeters
     * @return array<string, mixed>
     */
    public function buildPipaSummary(
        Collection $pipaSessions,
        ProjectSetting $setting,
        ?array $cappedMeters = null
    ): array {
        $targetMeter = ($setting->target_pipa_meter !== null && (float) $setting->target_pipa_meter > 0)
            ? (float) $setting->target_pipa_meter
            : null;

        $totalMeter = 0.0;
        $totalFoto = 0;
        foreach ($pipaSessions as $sesi) {
            $meter = $cappedMeters !== null && array_key_exists((int) $sesi->id, $cappedMeters)
                ? (float) $cappedMeters[(int) $sesi->id]
                : (float) ($sesi->panjang_pipa_meter ?? 0);
            $totalMeter += max(0.0, $meter);
            $totalFoto += $sesi->fotoKegiatan->count();
        }

        if ($cappedMeters !== null && $targetMeter !== null) {
            $totalMeter = min($totalMeter, $targetMeter);
        }

        $totalMeter = round($totalMeter, 2);
        $percent = ($targetMeter && $targetMeter > 0)
            ? min(100, round(($totalMeter / $targetMeter) * 100, 1))
            : null;

        return [
            'total_sessions' => $pipaSessions->count(),
            'total_meter' => $totalMeter,
            'target_meter' => $targetMeter,
            'percent' => $percent,
            'total_foto' => $totalFoto,
            'capped_meters' => $cappedMeters ?? [],
        ];
    }

    /**
     * Render PDF resmi Laporan Progres Pekerjaan:
     * - Bagian I & II (Matriks SR + Rekap Jalur Pipa + Tanda Tangan): A4 Landscape
     * - Bagian III (Lampiran Dokumentasi Foto, bila withPhotos=true & ada foto): A4 Portrait
     *   dengan dimensi foto proporsional eksak (0% gepeng) lalu digabung menjadi 1 file PDF tunggal.
     *
     * @param  Collection<int, PenerimaBantuan>  $penerimaList
     * @param  array<string, mixed>  $summary
     * @param  Collection<int, AbsensiKegiatan>|null  $pipaSessions
     * @param  array<string, mixed>|null  $pipaSummary
     */
    public function renderProgresPenerimaPdf(
        ProjectSetting $setting,
        Collection $penerimaList,
        array $summary,
        ?string $filterLabel = null,
        ?Collection $pipaSessions = null,
        ?array $pipaSummary = null,
        bool $withPhotos = false
    ): string {
        $generatedAt = now();
        $pipaSessions ??= collect();
        $pipaSummary ??= $this->buildPipaSummary($pipaSessions, $setting);

        $galleries = $withPhotos
            ? $this->buildPhotoGalleries($penerimaList, $pipaSessions, $pipaSummary['capped_meters'] ?? null)
            : ['pipa_groups' => [], 'sr_groups' => []];

        $hasPortraitAttachment = $withPhotos
            && (count($galleries['pipa_groups']) > 0 || count($galleries['sr_groups']) > 0);

        $mainHtml = view('pdf.progres-penerima', [
            'setting' => $setting,
            'penerimaList' => $penerimaList,
            'summary' => $summary,
            'pipaSessions' => $pipaSessions,
            'pipaSummary' => $pipaSummary,
            'withPhotos' => $withPhotos,
            'hasPortraitAttachment' => $hasPortraitAttachment,
            'filterLabel' => $filterLabel,
            'tahapSr' => AbsensiKegiatan::TAHAP_SR,
            'tahapPipa' => AbsensiKegiatan::TAHAP_PIPA,
            'generatedAt' => $generatedAt,
        ])->render();

        $footerLeft = sprintf(
            'Laporan Progres Pekerjaan — %s (Desa %s) | Dicetak %s WIB',
            $setting->nama_proyek,
            $setting->desa_default,
            $generatedAt->format('d/m/Y H:i')
        );

        $dompdfMain = $this->renderDompdfInstance($mainHtml, 'landscape', $hasPortraitAttachment);
        $mainPageCount = $dompdfMain->getCanvas()->get_page_count();

        if (! $hasPortraitAttachment) {
            $this->stampFooter($dompdfMain, $footerLeft, 0, $mainPageCount);

            return $dompdfMain->output();
        }

        // Render Lembar Lampiran Foto pada kertas A4 Portrait sejati (grid 2 foto besar per baris)
        $attachHtml = view('pdf.lampiran-foto', [
            'setting' => $setting,
            'filterLabel' => $filterLabel,
            'pipaPhotoGroups' => $galleries['pipa_groups'],
            'srPhotoGroups' => $galleries['sr_groups'],
            'generatedAt' => $generatedAt,
        ])->render();

        $dompdfAttach = $this->renderDompdfInstance($attachHtml, 'portrait', true);
        $attachPageCount = $dompdfAttach->getCanvas()->get_page_count();
        $grandTotalPages = $mainPageCount + $attachPageCount;

        $this->stampFooter($dompdfMain, $footerLeft, 0, $grandTotalPages);
        $this->stampFooter($dompdfAttach, $footerLeft, $mainPageCount, $grandTotalPages);

        return $this->pdfMerger->merge([
            $dompdfMain->output(),
            $dompdfAttach->output(),
        ]);
    }

    /**
     * Susun kelompok foto dokumentasi (Pipa & SR) dengan thumbnail GD hemat RAM & dimensi cetak proporsional eksak.
     *
     * @param  Collection<int, PenerimaBantuan>  $penerimaList
     * @param  Collection<int, AbsensiKegiatan>  $pipaSessions
     * @param  array<int, float>|null  $cappedMeters
     * @return array{pipa_groups: array<int, array<string, mixed>>, sr_groups: array<int, array<string, mixed>>}
     */
    private function buildPhotoGalleries(
        Collection $penerimaList,
        Collection $pipaSessions,
        ?array $cappedMeters = null
    ): array {
        $pipaGroups = [];
        $pipaStageOrder = array_flip(AbsensiKegiatan::TAHAP_PIPA);

        foreach ($pipaSessions as $idx => $sesi) {
            if ($sesi->fotoKegiatan->isEmpty()) {
                continue;
            }

            $sortedFotos = $sesi->fotoKegiatan->sortBy(function (FotoKegiatan $f) use ($pipaStageOrder) {
                return [
                    $pipaStageOrder[$f->tahap_pekerjaan ?? ''] ?? 99,
                    $f->id,
                ];
            });

            $cards = [];
            foreach ($sortedFotos as $foto) {
                $prepared = $this->preparePdfPhotoData($foto);
                if (! $prepared) {
                    continue;
                }
                $cards[] = [
                    'data_uri' => $prepared['data_uri'],
                    'w_pt' => $prepared['w_pt'],
                    'h_pt' => $prepared['h_pt'],
                    'stage' => $foto->tahap_pekerjaan ?: ($sesi->tahap_pekerjaan ?: 'Dokumentasi Pipa'),
                    'date' => $sesi->tanggal ? $sesi->tanggal->translatedFormat('d M Y') : '-',
                ];
            }

            if (count($cards) === 0) {
                continue;
            }

            $meterVal = $cappedMeters !== null && array_key_exists((int) $sesi->id, $cappedMeters)
                ? (float) $cappedMeters[(int) $sesi->id]
                : ($sesi->panjang_pipa_meter !== null ? (float) $sesi->panjang_pipa_meter : null);

            $pipaGroups[] = [
                'title' => sprintf(
                    'Sesi Pipa #%d — %s',
                    $idx + 1,
                    $sesi->lokasi_titik ?: 'Jalur Pipa Proyek'
                ),
                'meta' => sprintf(
                    'Tanggal: %s%s · %d foto',
                    $sesi->tanggal ? $sesi->tanggal->translatedFormat('d M Y') : '-',
                    $meterVal !== null ? ' · Panjang: ' . number_format($meterVal, 1, ',', '.') . ' m' : '',
                    count($cards)
                ),
                'photos' => $cards,
            ];
        }

        $srGroups = [];
        $srStageOrder = array_flip(AbsensiKegiatan::TAHAP_SR);

        foreach ($penerimaList as $penerima) {
            $allSrFotos = collect();
            foreach ($penerima->absensiKegiatan as $keg) {
                foreach ($keg->fotoKegiatan as $foto) {
                    $allSrFotos->push([
                        'foto' => $foto,
                        'tanggal' => $keg->tanggal,
                        'fallback_stage' => $keg->tahap_pekerjaan,
                    ]);
                }
            }

            if ($allSrFotos->isEmpty()) {
                continue;
            }

            $sortedSrFotos = $allSrFotos->sortBy(function (array $entry) use ($srStageOrder) {
                $stage = (string) ($entry['foto']->tahap_pekerjaan ?: $entry['fallback_stage'] ?: '');

                return [
                    $srStageOrder[$stage] ?? 99,
                    $entry['foto']->id,
                ];
            });

            $cards = [];
            foreach ($sortedSrFotos as $entry) {
                /** @var FotoKegiatan $foto */
                $foto = $entry['foto'];
                $prepared = $this->preparePdfPhotoData($foto);
                if (! $prepared) {
                    continue;
                }
                $cards[] = [
                    'data_uri' => $prepared['data_uri'],
                    'w_pt' => $prepared['w_pt'],
                    'h_pt' => $prepared['h_pt'],
                    'stage' => $foto->tahap_pekerjaan ?: ($entry['fallback_stage'] ?: 'Dokumentasi SR'),
                    'date' => $entry['tanggal'] ? $entry['tanggal']->translatedFormat('d M Y') : '-',
                ];
            }

            if (count($cards) === 0) {
                continue;
            }

            $prog = $penerima->srProgress();
            $srGroups[] = [
                'title' => ($penerima->no_urut_pdf ? '#' . $penerima->no_urut_pdf . ' ' : '') . $penerima->nama,
                'meta' => sprintf(
                    'Lokasi: %s · Progres: %d%% (%d/%d tahap) · Status: %s · %d foto',
                    $penerima->lokasi_titik ?: ('Desa ' . $penerima->desa),
                    $prog['percent'],
                    $prog['completed_count'],
                    $prog['total'],
                    $penerima->statusLabel(),
                    count($cards)
                ),
                'photos' => $cards,
            ];
        }

        return [
            'pipa_groups' => $pipaGroups,
            'sr_groups' => $srGroups,
        ];
    }

    /**
     * Hasilkan thumbnail JPEG hemat RAM (sisi terpanjang maks 640px, kualitas 72%)
     * beserta dimensi cetak proporsional eksak (w_pt, h_pt) agar 100% anti-gepeng di Dompdf.
     *
     * @return array{data_uri: string, w_pt: float, h_pt: float}|null
     */
    private function preparePdfPhotoData(
        FotoKegiatan $foto,
        int $maxThumbDim = 640,
        float $maxBoxW = 228.0,
        float $maxBoxH = 240.0
    ): ?array {
        $cleanPath = ltrim(str_replace(['..', '\\'], ['', '/'], (string) $foto->file_path), '/');
        if ($cleanPath === '') {
            return null;
        }

        $binary = null;
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($cleanPath)) {
                $binary = Storage::disk($disk)->get($cleanPath);
                break;
            }
        }

        if (! is_string($binary) || $binary === '') {
            return null;
        }

        if (! function_exists('imagecreatefromstring')) {
            return [
                'data_uri' => 'data:image/jpeg;base64,' . base64_encode($binary),
                'w_pt' => $maxBoxW,
                'h_pt' => round($maxBoxW * 0.75, 1),
            ];
        }

        try {
            $img = @imagecreatefromstring($binary);
            if (! $img) {
                return null;
            }

            $origW = imagesx($img);
            $origH = imagesy($img);
            if ($origW <= 0 || $origH <= 0) {
                imagedestroy($img);

                return null;
            }

            $newW = $origW;
            $newH = $origH;

            if ($origW > $maxThumbDim || $origH > $maxThumbDim) {
                if ($origW >= $origH) {
                    $newW = $maxThumbDim;
                    $newH = max(1, (int) round(($origH * $newW) / $origW));
                } else {
                    $newH = $maxThumbDim;
                    $newW = max(1, (int) round(($origW * $newH) / $origH));
                }

                $resized = imagecreatetruecolor($newW, $newH);
                imagecopyresampled($resized, $img, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
                imagedestroy($img);
                $img = $resized;
            }

            ob_start();
            imagejpeg($img, null, 72);
            $thumbBytes = ob_get_clean();
            imagedestroy($img);

            if (! is_string($thumbBytes) || $thumbBytes === '') {
                return null;
            }

            // Skala seragam (uniform scale) mempertahankan 100% rasio aspek asli tanpa mengandalkan object-fit
            $scale = min($maxBoxW / $newW, $maxBoxH / $newH);
            $dispW = round($newW * $scale, 1);
            $dispH = round($newH * $scale, 1);

            return [
                'data_uri' => 'data:image/jpeg;base64,' . base64_encode($thumbBytes),
                'w_pt' => $dispW,
                'h_pt' => $dispH,
            ];
        } catch (Throwable) {
            return null;
        }
    }

    private function renderDompdfInstance(string $html, string $orientation = 'landscape', bool $heavyPhotos = false): Dompdf
    {
        @set_time_limit($heavyPhotos ? 300 : 180);
        @ini_set('memory_limit', $heavyPhotos ? '512M' : '256M');

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        return $dompdf;
    }

    private function stampFooter(Dompdf $dompdf, string $footerLeft, int $pageOffset, int $grandTotalPages): void
    {
        $canvas = $dompdf->getCanvas();
        $canvas->page_script(function (int $pageNum, int $localCount, $pdf, $fontMetrics) use ($footerLeft, $pageOffset, $grandTotalPages): void {
            $font = $fontMetrics->getFont('DejaVu Sans', 'normal');
            $w = $pdf->get_width();
            $h = $pdf->get_height();
            $globalPage = $pageNum + $pageOffset;
            $total = max($grandTotalPages, $localCount + $pageOffset);

            $pdf->line(34, $h - 32, $w - 34, $h - 32, [0.80, 0.84, 0.90], 0.6);
            $pdf->text(34, $h - 26, $footerLeft, $font, 7, [0.38, 0.41, 0.46]);
            $pdf->text($w - 110, $h - 26, "Halaman {$globalPage} dari {$total}", $font, 7, [0.38, 0.41, 0.46]);
        });
    }
}
