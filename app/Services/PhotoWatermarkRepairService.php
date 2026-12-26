<?php

namespace App\Services;

use App\Models\AbsensiKegiatan;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\ProjectSetting;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PhotoWatermarkRepairService
{
    public function __construct(
        private readonly LocationNormalizerService $locationNormalizer
    ) {}

    /**
     * Hitung ringkasan data & foto yang terdampak salah deteksi nama desa ("Marga Mulya")
     * atau yang menggunakan koordinat GPS.
     *
     * @return array<string, int>
     */
    public function inspect(?ProjectSetting $setting = null): array
    {
        $absensiMarga = AbsensiKegiatan::query()
            ->whereRaw("LOWER(COALESCE(lokasi_titik, '')) LIKE ?", ['%marga%mulya%'])
            ->count();

        $penerimaMarga = PenerimaBantuan::query()
            ->where(function ($q) {
                $q->whereRaw("LOWER(COALESCE(lokasi_titik, '')) LIKE ?", ['%marga%mulya%'])
                    ->orWhereRaw("LOWER(COALESCE(desa, '')) LIKE ?", ['%marga%mulya%']);
            })
            ->count();

        $photosAffected = FotoKegiatan::query()
            ->whereHas('kegiatan', function ($q) {
                $q->whereRaw("LOWER(COALESCE(lokasi_titik, '')) LIKE ?", ['%marga%mulya%'])
                    ->orWhere(function ($gpsQ) {
                        $gpsQ->whereNotNull('latitude')->whereNotNull('longitude');
                    });
            })
            ->count();

        $photosMergedSr = FotoKegiatan::query()
            ->where(function ($q) {
                $q->where('tahap_pekerjaan', AbsensiKegiatan::TAHAP_SR_GALIAN_PASANG)
                    ->orWhereIn('tahap_pekerjaan', array_keys(AbsensiKegiatan::LEGACY_TAHAP_SR_MAP));
            })
            ->count();

        $photosTotal = FotoKegiatan::query()->count();

        return [
            'absensi_marga_mulya' => $absensiMarga,
            'penerima_marga_mulya' => $penerimaMarga,
            'photos_affected' => $photosAffected,
            'photos_merged_sr' => $photosMergedSr,
            'photos_total' => $photosTotal,
        ];
    }

    /**
     * Jalankan perbaikan alamat database, penyelarasan tahap SR gabungan, & render ulang watermark foto lama.
     *
     * @param  string  $scope  'affected' (Marga Mulya / ber-GPS), 'merged-sr' (tahap SR gabungan baru), atau 'all' (semua foto)
     * @return array{
     *   db_absensi_updated: int,
     *   db_penerima_updated: int,
     *   photos_scanned: int,
     *   photos_repaired: int,
     *   photos_skipped: int,
     *   photos_failed: int,
     *   errors: array<int, string>
     * }
     */
    public function repairBatch(
        string $scope = 'affected',
        bool $dryRun = false,
        ?int $singleKegiatanId = null
    ): array {
        $setting = ProjectSetting::current();

        // Pastikan nama tahap SR lama di DB ikut terpetakan ke tahap gabungan terbaru sebelum render watermark
        if (! $dryRun) {
            $this->normalizeLegacySrStagesInDb($singleKegiatanId);
        }

        // Kumpulkan ID foto yang perlu diperbaiki SEBELUM membersihkan kata "Marga Mulya" di DB
        $photoQuery = FotoKegiatan::query()
            ->with(['kegiatan.penerimaBantuan:id,nama,lokasi_titik'])
            ->orderBy('id');

        if ($singleKegiatanId !== null) {
            $photoQuery->where('absensi_kegiatan_id', $singleKegiatanId);
        } elseif ($scope === 'merged-sr') {
            $photoQuery->where(function ($q) {
                $q->where('tahap_pekerjaan', AbsensiKegiatan::TAHAP_SR_GALIAN_PASANG)
                    ->orWhereIn('tahap_pekerjaan', array_keys(AbsensiKegiatan::LEGACY_TAHAP_SR_MAP));
            });
        } elseif ($scope !== 'all') {
            $photoQuery->whereHas('kegiatan', function ($q) {
                $q->whereRaw("LOWER(COALESCE(lokasi_titik, '')) LIKE ?", ['%marga%mulya%'])
                    ->orWhere(function ($gpsQ) {
                        $gpsQ->whereNotNull('latitude')->whereNotNull('longitude');
                    });
            });
        }

        $targetPhotoIds = $photoQuery->pluck('id')->all();

        // 1. Bersihkan nama desa "Marga Mulya" & duplikasi alamat pada database
        $dbStats = $this->repairDatabaseLocations($setting, $dryRun, $singleKegiatanId);

        // 2. Render ulang panel watermark foto lama (dengan backup otomatis)
        $repaired = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];

        if (count($targetPhotoIds) > 0) {
            $photos = FotoKegiatan::query()
                ->with(['kegiatan.penerimaBantuan:id,nama,lokasi_titik'])
                ->whereIn('id', $targetPhotoIds)
                ->orderBy('id')
                ->get();

            foreach ($photos as $foto) {
                $res = $this->repairSinglePhoto($foto, $setting, $dryRun);
                if ($res['status'] === 'repaired') {
                    $repaired++;
                } elseif ($res['status'] === 'skipped') {
                    $skipped++;
                } else {
                    $failed++;
                    if (! empty($res['error'])) {
                        $errors[] = "Foto #{$foto->id}: {$res['error']}";
                    }
                }
            }
        }

        return [
            'db_absensi_updated' => $dbStats['absensi_updated'],
            'db_penerima_updated' => $dbStats['penerima_updated'],
            'photos_scanned' => count($targetPhotoIds),
            'photos_repaired' => $repaired,
            'photos_skipped' => $skipped,
            'photos_failed' => $failed,
            'errors' => array_slice($errors, 0, 10),
        ];
    }

    /**
     * Bersihkan "Marga Mulya" & duplikasi koma pada tabel absensi_kegiatan & penerima_bantuan.
     *
     * @return array{absensi_updated: int, penerima_updated: int}
     */
    public function repairDatabaseLocations(
        ?ProjectSetting $setting = null,
        bool $dryRun = false,
        ?int $singleKegiatanId = null
    ): array {
        $setting ??= ProjectSetting::current();
        $desaDefault = trim($setting->desa_default ?: 'Tanjung Makmur');
        $absensiUpdated = 0;
        $penerimaUpdated = 0;

        $absensiQuery = AbsensiKegiatan::query()->whereNotNull('lokasi_titik');
        if ($singleKegiatanId !== null) {
            $absensiQuery->where('id', $singleKegiatanId);
        }

        foreach ($absensiQuery->get(['id', 'lokasi_titik']) as $keg) {
            $clean = $this->locationNormalizer->normalizeAddress($keg->lokasi_titik, $setting);
            if ($clean !== '' && $clean !== $keg->lokasi_titik) {
                $absensiUpdated++;
                if (! $dryRun) {
                    $keg->update(['lokasi_titik' => $clean]);
                }
            }
        }

        if ($singleKegiatanId === null) {
            foreach (PenerimaBantuan::query()->get(['id', 'desa', 'lokasi_titik']) as $p) {
                $updates = [];
                if ($this->locationNormalizer->containsMisdetectedVillage($p->desa)) {
                    $updates['desa'] = $desaDefault;
                }
                if ($p->lokasi_titik !== null && trim($p->lokasi_titik) !== '') {
                    $cleanLok = $this->locationNormalizer->normalizeAddress($p->lokasi_titik, $setting);
                    if ($cleanLok !== '' && $cleanLok !== $p->lokasi_titik) {
                        $updates['lokasi_titik'] = $cleanLok;
                    }
                }
                if (count($updates) > 0) {
                    $penerimaUpdated++;
                    if (! $dryRun) {
                        $p->update($updates);
                    }
                }
            }
        }

        return [
            'absensi_updated' => $absensiUpdated,
            'penerima_updated' => $penerimaUpdated,
        ];
    }

    private function normalizeLegacySrStagesInDb(?int $singleKegiatanId = null): void
    {
        $legacyNames = array_keys(AbsensiKegiatan::LEGACY_TAHAP_SR_MAP);
        $mergedName = AbsensiKegiatan::TAHAP_SR_GALIAN_PASANG;

        $fotoQuery = FotoKegiatan::query()->whereIn('tahap_pekerjaan', $legacyNames);
        if ($singleKegiatanId !== null) {
            $fotoQuery->where('absensi_kegiatan_id', $singleKegiatanId);
        }
        $fotoQuery->update(['tahap_pekerjaan' => $mergedName]);

        $kegQuery = AbsensiKegiatan::query()->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_SR);
        if ($singleKegiatanId !== null) {
            $kegQuery->where('id', $singleKegiatanId);
        }

        foreach ($kegQuery->get() as $keg) {
            $rawStages = is_array($keg->tahapan_pekerjaan) ? $keg->tahapan_pekerjaan : [];
            $hasLegacy = in_array($keg->tahap_pekerjaan, $legacyNames, true)
                || count(array_intersect($rawStages, $legacyNames)) > 0;

            if ($hasLegacy) {
                $normalized = $keg->allTahap();
                $keg->update([
                    'tahap_pekerjaan' => $normalized[0] ?? $mergedName,
                    'tahapan_pekerjaan' => $normalized,
                ]);
            }
        }
    }

    /**
     * Deteksi panel watermark lama (garis aksen biru #60a5fa), backup foto, lalu gambar ulang
     * panel watermark dengan alamat Desa Tanjung Makmur yang bersih memakai PHP GD + FreeType.
     *
     * @return array{status: string, detected_box_y: ?int, error: ?string}
     */
    public function repairSinglePhoto(FotoKegiatan $foto, ?ProjectSetting $setting = null, bool $dryRun = false): array
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagettftext')) {
            return ['status' => 'failed', 'detected_box_y' => null, 'error' => 'Ekstensi PHP GD/FreeType tidak tersedia.'];
        }

        $setting ??= ProjectSetting::current();
        $foto->loadMissing(['kegiatan.penerimaBantuan:id,nama,lokasi_titik']);
        $kegiatan = $foto->kegiatan;
        if (! $kegiatan) {
            return ['status' => 'skipped', 'detected_box_y' => null, 'error' => null];
        }

        $disk = null;
        foreach (['local', 'public'] as $candidate) {
            if (Storage::disk($candidate)->exists($foto->file_path)) {
                $disk = $candidate;
                break;
            }
        }
        if ($disk === null) {
            return ['status' => 'skipped', 'detected_box_y' => null, 'error' => 'File fisik foto tidak ditemukan.'];
        }

        $fontRegular = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $fontBold = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        if (! is_file($fontRegular) || ! is_file($fontBold)) {
            return ['status' => 'failed', 'detected_box_y' => null, 'error' => 'Font DejaVuSans tidak ditemukan.'];
        }

        try {
            $backupPath = 'kegiatan_backup_wm/' . ltrim($foto->file_path, '/');
            $hasBackup = Storage::disk('local')->exists($backupPath);

            // Jika backup asli sudah tersedia, baca dari backup agar render ulang berulang tidak menurunkan kualitas JPEG
            $binary = $hasBackup
                ? Storage::disk('local')->get($backupPath)
                : Storage::disk($disk)->get($foto->file_path);

            if (! is_string($binary) || $binary === '') {
                return ['status' => 'failed', 'detected_box_y' => null, 'error' => 'File foto kosong.'];
            }

            $img = @imagecreatefromstring($binary);
            if (! $img) {
                return ['status' => 'failed', 'detected_box_y' => null, 'error' => 'Format gambar tidak dapat dibaca GD.'];
            }

            $width = imagesx($img);
            $height = imagesy($img);
            if ($width < 100 || $height < 100) {
                imagedestroy($img);

                return ['status' => 'skipped', 'detected_box_y' => null, 'error' => null];
            }

            $detectedBoxY = $this->detectWatermarkTopY($img, $width, $height);

            if ($dryRun) {
                imagedestroy($img);

                return ['status' => 'repaired', 'detected_box_y' => $detectedBoxY, 'error' => null];
            }

            // Backup file asli sebelum modifikasi pertama kali
            if (! $hasBackup) {
                Storage::disk('local')->put($backupPath, $binary);
            }

            // Susun teks watermark bersih sesuai data kegiatan & pengaturan proyek
            $jenisLabel = $kegiatan->isSr() ? 'PEMASANGAN SR' : 'PEMASANGAN JALUR PIPA';
            $rawTahap = $foto->tahap_pekerjaan ?: $kegiatan->tahap_pekerjaan;
            $tahap = trim((string) (AbsensiKegiatan::normalizeStageName($rawTahap, $kegiatan->jenis_pekerjaan) ?? ''));
            $headerText = 'HAMP PAMSIMAS 2026 | ' . $jenisLabel . ($tahap !== '' ? ' - ' . $tahap : '');

            $bodyTexts = [];
            if ($kegiatan->isSr() && $kegiatan->penerimaBantuan?->nama) {
                $bodyTexts[] = 'Penerima: ' . $kegiatan->penerimaBantuan->nama;
            }

            $alamatBersih = $this->locationNormalizer->buildWatermarkAddress(
                $kegiatan->lokasi_titik ?: $kegiatan->penerimaBantuan?->lokasi_titik,
                $setting
            );
            $bodyTexts[] = 'Alamat: ' . $alamatBersih;

            $tglKerjaStr = $kegiatan->tanggal ? $kegiatan->tanggal->translatedFormat('d M Y') : '-';
            $createdAtStr = $foto->created_at ? $foto->created_at->translatedFormat('d M Y H:i') . ' WIB' : $tglKerjaStr;
            $isBackdated = $kegiatan->tanggal && $foto->created_at
                && $kegiatan->tanggal->toDateString() !== $foto->created_at->toDateString();
            $timeStr = $isBackdated
                ? "Tgl Kerja: {$tglKerjaStr} (Input: {$createdAtStr})"
                : $createdAtStr;

            if ($kegiatan->latitude !== null && $kegiatan->longitude !== null) {
                $latStr = number_format((float) $kegiatan->latitude, 5, '.', '');
                $lngStr = number_format((float) $kegiatan->longitude, 5, '.', '');
                $bodyTexts[] = "GPS: {$latStr}, {$lngStr} | {$timeStr}";
            } else {
                $bodyTexts[] = "Waktu: {$timeStr}";
            }

            // Hitung ukuran font (GD imagettftext menggunakan pt; 1pt ~= 1.333px)
            $baseFontPx = max(14, (int) round($width * 0.020));
            $titleFontPx = (int) round($baseFontPx * 1.10);
            $baseFontPt = max(10.0, $baseFontPx * 0.74);
            $titleFontPt = max(11.0, $titleFontPx * 0.74);

            $padX = (int) round($width * 0.028);
            $padY = (int) round($baseFontPx * 0.72);
            $headerLineHeight = (int) round($titleFontPx * 1.32);
            $lineHeight = (int) round($baseFontPx * 1.38);
            $maxTextWidth = max(60, $width - ($padX * 2));

            $headerLines = $this->wrapTtfLines($headerText, $titleFontPt, $fontBold, $maxTextWidth);
            $bodyLines = [];
            foreach ($bodyTexts as $bt) {
                array_push($bodyLines, ...$this->wrapTtfLines($bt, $baseFontPt, $fontRegular, $maxTextWidth));
            }

            $gapAfterHeader = (int) round($baseFontPx * 0.35);
            $contentHeight = ($padY * 2)
                + (count($headerLines) * $headerLineHeight)
                + $gapAfterHeader
                + (count($bodyLines) * $lineHeight);

            $neededBoxY = max(0, $height - $contentHeight);
            // Tutup seluruh panel lama bila terdeteksi agar 0% teks lama ("Marga Mulya") tertinggal
            $boxY = $detectedBoxY !== null ? min($detectedBoxY, $neededBoxY) : $neededBoxY;
            $panelHeight = $height - $boxY;

            // Gambar panel gelap solid (#0f172a) menutupi panel lama secara bersih
            $bgColor = imagecolorallocate($img, 15, 23, 42);
            $accentColor = imagecolorallocate($img, 96, 165, 250); // #60a5fa
            $titleColor = imagecolorallocate($img, 219, 234, 254); // #dbeafe
            $textColor = imagecolorallocate($img, 255, 255, 255);

            imagefilledrectangle($img, 0, $boxY, $width - 1, $height - 1, $bgColor);

            // Garis aksen biru atas
            $accentH = max(3, (int) round($width * 0.004));
            imagefilledrectangle($img, 0, $boxY, $width - 1, min($height - 1, $boxY + $accentH - 1), $accentColor);

            // Pusatkan blok teks secara vertikal di dalam panel agar rapi bila panel lama sedikit lebih tinggi
            $extraVertical = max(0, $panelHeight - $contentHeight);
            $cursorY = $boxY + $padY + (int) floor($extraVertical / 2);

            foreach ($headerLines as $hLine) {
                $cursorY += $headerLineHeight;
                imagettftext($img, $titleFontPt, 0, $padX, min($height - 4, $cursorY), $titleColor, $fontBold, $hLine);
            }

            $cursorY += $gapAfterHeader;
            foreach ($bodyLines as $bLine) {
                $cursorY += $lineHeight;
                imagettftext($img, $baseFontPt, 0, $padX, min($height - 4, $cursorY), $textColor, $fontRegular, $bLine);
            }

            ob_start();
            imagejpeg($img, null, 82);
            $outputBinary = ob_get_clean();
            imagedestroy($img);

            if (! is_string($outputBinary) || $outputBinary === '') {
                return ['status' => 'failed', 'detected_box_y' => $detectedBoxY, 'error' => 'Gagal menghasilkan file JPEG baru.'];
            }

            Storage::disk($disk)->put($foto->file_path, $outputBinary);
            $foto->update([
                'ukuran_kb' => max(1, (int) ceil(strlen($outputBinary) / 1024)),
                'has_watermark' => true,
            ]);

            return ['status' => 'repaired', 'detected_box_y' => $detectedBoxY, 'error' => null];
        } catch (Throwable $e) {
            return ['status' => 'failed', 'detected_box_y' => null, 'error' => $e->getMessage()];
        }
    }

    /**
     * Deteksi koordinat Y garis aksen biru #60a5fa pada bagian atas panel watermark photo-watermark.js.
     */
    private function detectWatermarkTopY(\GdImage $img, int $width, int $height): ?int
    {
        $minY = (int) floor($height * 0.50);
        $maxY = max($minY, $height - 25);
        $sampleCount = 24;
        $stepX = max(1, (int) floor($width / ($sampleCount + 1)));

        $detectedTop = null;

        for ($y = $maxY; $y >= $minY; $y--) {
            $blueHits = 0;
            $samples = 0;

            for ($x = $stepX; $x < $width - $stepX; $x += $stepX) {
                $rgb = imagecolorat($img, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $samples++;

                // Garis aksen #60a5fa (96, 165, 250) dengan toleransi kompresi JPEG
                if ($b >= 170 && ($b - $r) >= 60 && $g >= 115 && $r <= 165) {
                    $blueHits++;
                }
            }

            if ($samples > 0 && ($blueHits / $samples) >= 0.70) {
                $detectedTop = $y;
            } elseif ($detectedTop !== null) {
                // Sudah melewati batas atas garis aksen biru
                break;
            }
        }

        // Mundur 2px agar artefak kompresi JPEG di tepi atas garis biru ikut bersih
        return $detectedTop !== null ? max(0, $detectedTop - 2) : null;
    }

    /**
     * @return array<int, string>
     */
    private function wrapTtfLines(string $text, float $fontSizePt, string $fontFile, int $maxWidthPx): array
    {
        $words = preg_split('/\s+/', trim($text)) ?: [];
        $words = array_values(array_filter($words, fn ($w) => $w !== ''));
        if (count($words) === 0) {
            return [];
        }

        $lines = [];
        $current = $words[0];

        for ($i = 1, $len = count($words); $i < $len; $i++) {
            $candidate = $current . ' ' . $words[$i];
            if ($this->measureTtfWidth($candidate, $fontSizePt, $fontFile) <= $maxWidthPx) {
                $current = $candidate;
            } else {
                $lines[] = $current;
                $current = $words[$i];
            }
        }
        $lines[] = $current;

        return $lines;
    }

    private function measureTtfWidth(string $text, float $fontSizePt, string $fontFile): int
    {
        $bbox = imagettfbbox($fontSizePt, 0, $fontFile, $text);
        if (! is_array($bbox)) {
            return strlen($text) * (int) round($fontSizePt);
        }

        return (int) abs($bbox[2] - $bbox[0]);
    }
}
