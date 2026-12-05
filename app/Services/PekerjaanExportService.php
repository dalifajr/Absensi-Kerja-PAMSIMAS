<?php

namespace App\Services;

use App\Models\AbsensiKegiatan;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\ProjectSetting;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class PekerjaanExportService
{
    public function __construct(
        private readonly ProjectMetricsService $metricsService,
        private readonly RekapPdfService $pdfService
    ) {}

    /**
     * Buat arsip ZIP berisi seluruh data pekerjaan & dokumentasi foto terpisah per folder
     * (Pemasangan_SR/{no}_{nama}/ dan Pemasangan_Jalur_Pipa/{tanggal}_{lokasi}/).
     *
     * @param  string  $scope  semua|sr|pipa
     */
    public function buildZipArchive(string $scope = 'semua'): string
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');

        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP zip tidak tersedia di server ini.');
        }

        $scope = in_array($scope, ['semua', 'sr', 'pipa'], true) ? $scope : 'semua';
        $tmpBase = tempnam(sys_get_temp_dir(), 'hamp_export_');
        if ($tmpBase === false) {
            throw new RuntimeException('Gagal membuat file sementara untuk arsip ZIP.');
        }
        $zipPath = $tmpBase . '.zip';
        @unlink($tmpBase);

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuka arsip ZIP untuk penulisan.');
        }

        try {
            $setting = ProjectSetting::current();
            $metrics = $this->metricsService->getDashboardMetrics();

            // 1. Ringkasan Proyek (TXT) + Bundel PDF Rekap HOK (khusus scope 'semua')
            $zip->addFromString('00_RINGKASAN_PROYEK.txt', $this->buildProjectSummaryText($setting, $metrics, $scope));

            if ($scope === 'semua') {
                [$allStart, $allEnd] = $this->metricsService->resolveAllPeriodRange($setting);
                $rekapAll = $this->metricsService->getHokRecap($allStart, $allEnd, 'semua');
                $hokBudget = $this->metricsService->getHokBudgetSummary($metrics);
                $zip->addFromString(
                    '00_REKAP_ABSENSI_HOK.pdf',
                    $this->pdfService->renderRekapPdf($setting, $rekapAll, true, $metrics, $hokBudget)
                );
            }

            // 2. Rekap Penerima SR (CSV)
            $penerimaList = PenerimaBantuan::query()
                ->with([
                    'absensiKegiatan' => fn ($q) => $q->with(['petugas:id,nama', 'fotoKegiatan'])->orderBy('tanggal')->orderBy('id'),
                ])
                ->orderByRaw('CASE WHEN no_urut_pdf IS NULL THEN 1 ELSE 0 END')
                ->orderBy('no_urut_pdf')
                ->orderBy('nama')
                ->get();

            if ($scope === 'semua' || $scope === 'sr') {
                $pipaForPdf = AbsensiKegiatan::query()
                    ->with(['fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan'])
                    ->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_PIPA)
                    ->orderBy('tanggal')
                    ->orderBy('id')
                    ->get();

                $zip->addFromString('01_REKAP_PENERIMA_SR.csv', $this->buildPenerimaCsv($penerimaList));
                $zip->addFromString(
                    '00_LAPORAN_PROGRES_SR.pdf',
                    $this->pdfService->renderProgresPenerimaPdf(
                        $setting,
                        $penerimaList,
                        $this->buildPenerimaSummary($penerimaList),
                        null,
                        $pipaForPdf,
                        $this->pdfService->buildPipaSummary($pipaForPdf, $setting),
                        false
                    )
                );
            }

            // 3. Log Semua Pekerjaan (CSV)
            $kegiatanQuery = AbsensiKegiatan::query()
                ->with(['penerimaBantuan:id,no_urut_pdf,nama,lokasi_titik', 'petugas:id,nama', 'fotoKegiatan'])
                ->orderBy('tanggal')
                ->orderBy('id');

            if ($scope === 'sr') {
                $kegiatanQuery->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_SR);
            } elseif ($scope === 'pipa') {
                $kegiatanQuery->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_PIPA);
            }

            $allKegiatan = $kegiatanQuery->get();
            $zip->addFromString('02_LOG_SEMUA_PEKERJAAN.csv', $this->buildKegiatanCsv($allKegiatan));

            // 4. Folder Pemasangan_SR/{no_urut}_{Nama_Penerima}/
            if ($scope === 'semua' || $scope === 'sr') {
                $srAddedFolders = 0;
                foreach ($penerimaList as $penerima) {
                    if ($penerima->absensiKegiatan->isEmpty()) {
                        continue;
                    }

                    $prefixNo = $penerima->no_urut_pdf
                        ? str_pad((string) $penerima->no_urut_pdf, 3, '0', STR_PAD_LEFT)
                        : 'ID' . $penerima->id;
                    $folderName = 'Pemasangan_SR/' . $prefixNo . '_' . $this->sanitizeSegment($penerima->nama);
                    $zip->addEmptyDir($folderName);
                    $srAddedFolders++;

                    $prog = $penerima->srProgress();
                    $summaryLines = [
                        'PENERIMA MANFAAT : ' . $penerima->nama,
                        'NO URUT PDF      : ' . ($penerima->no_urut_pdf ?? '-'),
                        'ID CPM           : ' . ($penerima->id_cpm ?: '-'),
                        'LOKASI           : ' . $penerima->fullLokasi(),
                        'STATUS SR        : ' . $penerima->statusLabel() . " ({$prog['percent']}% / {$prog['completed_count']} dari {$prog['total']} tahap)",
                        'TANGGAL SELESAI  : ' . ($penerima->tanggal_selesai?->toDateString() ?? '-'),
                        'TAHAP SELESAI    : ' . (count($prog['completed']) ? implode(', ', $prog['completed']) : '-'),
                        '',
                        'RIWAYAT PEKERJAAN:',
                    ];

                    $photoSeq = 0;
                    foreach ($penerima->absensiKegiatan as $keg) {
                        $stages = $keg->allTahap();
                        $petugasNames = $keg->petugas->pluck('nama')->implode(', ');
                        $summaryLines[] = sprintf(
                            '- %s [%s] | Tahap: %s | Petugas (%d): %s | Sumber: %s | Catatan: %s',
                            $keg->tanggal->toDateString(),
                            $keg->sesiLabel(),
                            count($stages) ? implode(', ', $stages) : '-',
                            $keg->petugas->count(),
                            $petugasNames ?: '-',
                            $keg->recorded_by ?: '-',
                            $keg->detail_kegiatan
                        );

                        foreach ($keg->fotoKegiatan as $foto) {
                            $photoSeq++;
                            $stageName = $foto->tahap_pekerjaan ?: ($keg->tahap_pekerjaan ?: 'Dokumentasi');
                            $stageIdx = array_search($stageName, AbsensiKegiatan::TAHAP_SR, true);
                            $stagePrefix = $stageIdx !== false ? str_pad((string) ($stageIdx + 1), 2, '0', STR_PAD_LEFT) : '99';
                            $ext = strtolower(pathinfo($foto->file_path, PATHINFO_EXTENSION) ?: 'jpg');
                            $fileName = sprintf(
                                '%s_%s_%s_%02d.%s',
                                $stagePrefix,
                                $this->sanitizeSegment($stageName),
                                $keg->tanggal->format('Y-m-d'),
                                $photoSeq,
                                $ext
                            );

                            $this->addPhotoToZip($zip, $foto, $folderName . '/' . $fileName);
                        }
                    }

                    $zip->addFromString($folderName . '/ringkasan.txt', implode("\n", $summaryLines) . "\n");
                }

                if ($srAddedFolders === 0) {
                    $zip->addFromString('Pemasangan_SR/README.txt', "Belum ada pekerjaan Pemasangan SR yang tercatat.\n");
                }
            }

            // 5. Folder Pemasangan_Jalur_Pipa/{YYYY-MM-DD}_{Lokasi}_{id}/
            if ($scope === 'semua' || $scope === 'pipa') {
                $pipaList = $allKegiatan->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_PIPA)->values();
                $pipaAdded = 0;

                foreach ($pipaList as $keg) {
                    $segLabel = $this->sanitizeSegment($keg->lokasi_titik ?: 'Jalur_Pipa');
                    $folderName = sprintf(
                        'Pemasangan_Jalur_Pipa/%s_%s_#%d',
                        $keg->tanggal->format('Y-m-d'),
                        substr($segLabel, 0, 45),
                        $keg->id
                    );
                    $zip->addEmptyDir($folderName);
                    $pipaAdded++;

                    $stages = $keg->allTahap();
                    $summaryLines = [
                        'JENIS PEKERJAAN : Pemasangan Jalur Pipa',
                        'TANGGAL         : ' . $keg->tanggal->toDateString(),
                        'STATUS SESI     : ' . $keg->sesiLabel() . ($keg->selesai_at ? ' (' . $keg->selesai_at->format('H:i') . ' WIB)' : ''),
                        'SUMBER INPUT    : ' . ($keg->recorded_by ?: '-'),
                        'LOKASI / SEGMEN : ' . ($keg->lokasi_titik ?: '-'),
                        'PANJANG PIPA    : ' . ($keg->panjang_pipa_meter !== null ? $keg->panjang_pipa_meter . ' meter' : '-'),
                        'TAHAPAN         : ' . (count($stages) ? implode(', ', $stages) : '-'),
                        'PETUGAS HADIR   : ' . ($keg->petugas->pluck('nama')->implode(', ') ?: '-'),
                        'CATATAN         : ' . $keg->detail_kegiatan,
                    ];

                    $photoSeq = 0;
                    foreach ($keg->fotoKegiatan as $foto) {
                        $photoSeq++;
                        $stageName = $foto->tahap_pekerjaan ?: ($keg->tahap_pekerjaan ?: 'Dokumentasi_Pipa');
                        $stageIdx = array_search($stageName, AbsensiKegiatan::TAHAP_PIPA, true);
                        $stagePrefix = $stageIdx !== false ? str_pad((string) ($stageIdx + 1), 2, '0', STR_PAD_LEFT) : '99';
                        $ext = strtolower(pathinfo($foto->file_path, PATHINFO_EXTENSION) ?: 'jpg');
                        $fileName = sprintf(
                            '%s_%s_%02d.%s',
                            $stagePrefix,
                            $this->sanitizeSegment($stageName),
                            $photoSeq,
                            $ext
                        );

                        $this->addPhotoToZip($zip, $foto, $folderName . '/' . $fileName);
                    }

                    $zip->addFromString($folderName . '/ringkasan.txt', implode("\n", $summaryLines) . "\n");
                }

                if ($pipaAdded === 0) {
                    $zip->addFromString('Pemasangan_Jalur_Pipa/README.txt', "Belum ada pekerjaan Pemasangan Jalur Pipa yang tercatat.\n");
                }
            }
        } finally {
            $zip->close();
        }

        return $zipPath;
    }

    private function addPhotoToZip(ZipArchive $zip, FotoKegiatan $foto, string $entryName): void
    {
        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($foto->file_path)) {
                $fullPath = Storage::disk($disk)->path($foto->file_path);
                if (is_file($fullPath) && is_readable($fullPath)) {
                    $zip->addFile($fullPath, $entryName);
                    // Foto JPEG/WebP sudah terkompresi: CM_STORE membuat pembuatan ZIP 10x lebih cepat
                    $zip->setCompressionName($entryName, ZipArchive::CM_STORE);
                    return;
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $metrics
     */
    private function buildProjectSummaryText(ProjectSetting $setting, array $metrics, string $scope): string
    {
        return implode("\n", [
            '====================================================================',
            'EKSPOR DATA PEKERJAAN & DOKUMENTASI - ' . $setting->nama_proyek,
            '====================================================================',
            'Desa / Kecamatan : Desa ' . $setting->desa_default . ', Kec. ' . $setting->kecamatan_default,
            'Tanggal Ekspor   : ' . now()->format('Y-m-d H:i:s') . ' WIB',
            'Cakupan Ekspor   : ' . strtoupper($scope),
            '',
            'RINGKASAN REALISASI:',
            "- Target SR              : {$metrics['target_sr']} titik ({$metrics['total_penerima']} penerima terdata)",
            "- Progres Tahapan SR     : {$metrics['persen_sr']}% ({$metrics['total_tahap_sr_tercapai']} / {$metrics['target_tahap_sr']} tahap)",
            "- SR Selesai (Serah Trm) : {$metrics['sr_selesai']} titik",
            "- SR Dalam Progres       : {$metrics['sr_progres']} titik",
            "- SR Belum Dimulai       : {$metrics['sr_belum']} titik",
            "- Jalur Pipa Terpasang   : {$metrics['total_pipa_meter']} meter ({$metrics['total_sesi_pipa']} sesi)",
            "- Total Laporan / Foto   : {$metrics['total_kegiatan']} laporan / {$metrics['total_foto']} foto",
            '====================================================================',
        ]) . "\n";
    }

    /**
     * @param  \Illuminate\Support\Collection<int, PenerimaBantuan>  $penerimaList
     * @return array<string, mixed>
     */
    private function buildPenerimaSummary($penerimaList): array
    {
        $totalRows = $penerimaList->count();
        $selesai = 0;
        $progres = 0;
        $belum = 0;
        $totalTahapDone = 0;
        $totalFoto = 0;
        $stageCounts = array_fill_keys(AbsensiKegiatan::TAHAP_SR, 0);

        foreach ($penerimaList as $item) {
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
        $avgPercent = $totalTahapTarget > 0 ? (int) round(($totalTahapDone / $totalTahapTarget) * 100) : 0;

        return [
            'total_rows' => $totalRows,
            'selesai' => $selesai,
            'progres' => $progres,
            'belum' => $belum,
            'total_tahap_done' => $totalTahapDone,
            'total_tahap_target' => $totalTahapTarget,
            'avg_percent' => $avgPercent,
            'total_foto' => $totalFoto,
            'stage_counts' => $stageCounts,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, PenerimaBantuan>  $penerimaList
     */
    private function buildPenerimaCsv($penerimaList): string
    {
        $headers = [
            'No',
            'No Urut PDF',
            'ID CPM',
            'Nama Penerima Manfaat',
            'Lokasi Titik',
            'Desa',
            'Kecamatan',
            'Titik Nol',
            'Pemasangan Klem Seadel',
            'Penggalian Pipa SR',
            'Pemasangan Rangkaian SR',
            'Pengecoran',
            'Serah Terima',
            'Progress (%)',
            'Status SR',
            'Tanggal Selesai',
            'Jumlah Laporan',
            'Jumlah Foto',
        ];

        $rows = [];
        $totalLaporan = 0;
        $totalFotoAll = 0;
        $totalSelesai = 0;

        foreach ($penerimaList as $i => $p) {
            $prog = $p->srProgress();
            $completedSet = array_flip($prog['completed']);
            $laporanCount = $p->absensiKegiatan->count();
            $fotoCount = $p->absensiKegiatan->sum(fn ($k) => $k->fotoKegiatan->count());
            $totalLaporan += $laporanCount;
            $totalFotoAll += $fotoCount;
            if ($p->status === PenerimaBantuan::STATUS_SELESAI) {
                $totalSelesai++;
            }

            $row = [
                $i + 1,
                $p->no_urut_pdf ?? '-',
                $p->id_cpm ? "'" . $p->id_cpm : '-',
                $p->nama,
                $p->lokasi_titik ?? '-',
                $p->desa,
                $p->kecamatan,
            ];

            foreach (AbsensiKegiatan::TAHAP_SR as $tahap) {
                $row[] = isset($completedSet[$tahap]) ? 'Selesai' : 'Belum';
            }

            $row[] = $prog['percent'] . '%';
            $row[] = $p->statusLabel();
            $row[] = $p->tanggal_selesai?->toDateString() ?? '-';
            $row[] = $laporanCount;
            $row[] = $fotoCount;

            $rows[] = $row;
        }

        $rows[] = [
            '',
            '',
            '',
            'TOTAL KESELURUHAN (' . $penerimaList->count() . ' Penerima)',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            $totalSelesai . ' Selesai',
            '',
            $totalLaporan,
            $totalFotoAll,
        ];

        return CsvExportHelper::build($headers, $rows);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, AbsensiKegiatan>  $kegiatanList
     */
    private function buildKegiatanCsv($kegiatanList): string
    {
        $headers = [
            'No', 'Tanggal', 'Jenis Pekerjaan', 'Status Sesi', 'Penerima Manfaat / Segmen',
            'Tahap Pekerjaan', 'Lokasi Titik', 'Panjang Pipa (m)',
            'Jumlah Petugas', 'Daftar Petugas Hadir', 'Jumlah Foto', 'Sumber Input', 'Catatan',
        ];

        $rows = [];
        foreach ($kegiatanList as $i => $k) {
            $stages = $k->allTahap();
            $rows[] = [
                $i + 1,
                $k->tanggal->toDateString(),
                $k->jenisLabel(),
                $k->sesiLabel(),
                $k->penerimaBantuan?->nama ?? ($k->lokasi_titik ?: 'Jalur Pipa'),
                count($stages) ? implode(', ', $stages) : '-',
                $k->lokasi_titik ?? '-',
                $k->panjang_pipa_meter ?? '-',
                $k->petugas->count(),
                $k->petugas->pluck('nama')->implode(', '),
                $k->fotoKegiatan->count(),
                $k->recorded_by ?: '-',
                $k->detail_kegiatan,
            ];
        }

        return CsvExportHelper::build($headers, $rows);
    }

    private function sanitizeSegment(string $value): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '_', trim($value)) ?? 'item';
        $clean = trim($clean, '._-');

        return $clean !== '' ? substr($clean, 0, 60) : 'item';
    }
}
