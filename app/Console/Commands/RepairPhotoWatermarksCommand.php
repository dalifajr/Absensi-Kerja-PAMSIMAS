<?php

namespace App\Console\Commands;

use App\Services\PhotoWatermarkRepairService;
use Illuminate\Console\Command;

class RepairPhotoWatermarksCommand extends Command
{
    protected $signature = 'hamp:repair-watermarks
        {--scope=affected : Pilih "affected" (Marga Mulya / ber-GPS), "merged-sr" (tahap SR gabungan), atau "all" (semua foto)}
        {--dry-run : Simulasi tanpa mengubah database maupun file foto}';

    protected $description = 'Perbaiki nama desa salah deteksi & tahap SR gabungan pada database serta render ulang watermark foto lama.';

    public function handle(PhotoWatermarkRepairService $service): int
    {
        $rawScope = strtolower((string) $this->option('scope'));
        $scope = in_array($rawScope, ['affected', 'merged-sr', 'all'], true) ? $rawScope : 'affected';
        $dryRun = (bool) $this->option('dry-run');

        $this->info(sprintf(
            'Memulai perbaikan lokasi & watermark foto (scope=%s%s)...',
            $scope,
            $dryRun ? ', DRY-RUN' : ''
        ));

        $result = $service->repairBatch($scope, $dryRun);

        $this->table(
            ['Metrik', 'Jumlah'],
            [
                ['Absensi (lokasi_titik) diperbaiki', $result['db_absensi_updated']],
                ['Penerima Manfaat diperbaiki', $result['db_penerima_updated']],
                ['Foto dipindai', $result['photos_scanned']],
                ['Foto watermark diperbaiki', $result['photos_repaired']],
                ['Foto dilewati', $result['photos_skipped']],
                ['Foto gagal', $result['photos_failed']],
            ]
        );

        if (! empty($result['errors'])) {
            foreach ($result['errors'] as $err) {
                $this->warn($err);
            }
        }

        $this->info($dryRun
            ? 'Simulasi selesai. Jalankan tanpa --dry-run untuk menerapkan perbaikan.'
            : 'Perbaikan selesai. Backup foto lama tersimpan aman di storage/app/private/kegiatan_backup_wm/.');

        return $result['photos_failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
