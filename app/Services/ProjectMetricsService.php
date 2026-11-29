<?php

namespace App\Services;

use App\Models\AbsensiKegiatan;
use App\Models\AbsensiPetugas;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\Petugas;
use App\Models\ProjectSetting;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ProjectMetricsService
{
    /**
     * Hitung ringkasan progres SR, Pipa, dan Estimasi Pekerjaan Selesai.
     *
     * @return array<string, mixed>
     */
    public function getDashboardMetrics(): array
    {
        $setting = ProjectSetting::current();

        $totalPenerima = PenerimaBantuan::query()->count();
        $srSelesai = PenerimaBantuan::query()->where('status', PenerimaBantuan::STATUS_SELESAI)->count();
        $srProgres = PenerimaBantuan::query()->where('status', PenerimaBantuan::STATUS_PROGRES)->count();
        $srBelum = max(0, $totalPenerima - $srSelesai - $srProgres);

        $targetSr = max(1, $setting->effectiveTargetSr($totalPenerima));
        $persenSr = min(100, round(($srSelesai / $targetSr) * 100, 1));
        $sisaSr = max(0, $targetSr - $srSelesai);

        $totalPipaMeter = (float) AbsensiKegiatan::query()
            ->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_PIPA)
            ->sum('panjang_pipa_meter');
        $totalSesiPipa = AbsensiKegiatan::query()
            ->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_PIPA)
            ->count();
        $targetPipa = $setting->target_pipa_meter ? (float) $setting->target_pipa_meter : null;
        $persenPipa = ($targetPipa && $targetPipa > 0)
            ? min(100, round(($totalPipaMeter / $targetPipa) * 100, 1))
            : null;

        $totalKegiatan = AbsensiKegiatan::query()->count();
        $totalFoto = FotoKegiatan::query()->count();
        $totalPetugasAktif = Petugas::query()->aktif()->count();
        $lastKegiatan = AbsensiKegiatan::query()->orderByDesc('tanggal')->orderByDesc('id')->first();

        // Hitung kecepatan harian SR (run-rate berdasarkan hari kerja aktif SR)
        $hariKerjaSr = AbsensiKegiatan::query()
            ->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_SR)
            ->selectRaw('COUNT(DISTINCT tanggal) as total_hari')
            ->value('total_hari');
        $hariKerjaSr = (int) ($hariKerjaSr ?? 0);

        $rataRataSrPerHari = ($hariKerjaSr > 0 && $srSelesai > 0)
            ? round($srSelesai / $hariKerjaSr, 2)
            : 0.0;

        $estimasiSisaHari = null;
        $proyeksiTanggalSelesai = null;
        $statusJadwal = 'belum_cukup_data';
        $statusJadwalLabel = 'Menunggu data pekerjaan SR selesai';

        if ($sisaSr === 0 && $totalPenerima > 0) {
            $estimasiSisaHari = 0;
            $proyeksiTanggalSelesai = PenerimaBantuan::query()
                ->where('status', PenerimaBantuan::STATUS_SELESAI)
                ->max('tanggal_selesai');
            $proyeksiTanggalSelesai = $proyeksiTanggalSelesai
                ? Carbon::parse($proyeksiTanggalSelesai)
                : now();
            $statusJadwal = 'selesai';
            $statusJadwalLabel = 'Target SR Tercapai 100%';
        } elseif ($rataRataSrPerHari > 0) {
            $estimasiSisaHari = (int) ceil($sisaSr / $rataRataSrPerHari);
            $proyeksiTanggalSelesai = now()->copy()->addDays($estimasiSisaHari);

            if ($setting->target_selesai) {
                $selisihHari = $proyeksiTanggalSelesai->diffInDays($setting->target_selesai, false);
                if ($selisihHari > 3) {
                    $statusJadwal = 'lebih_cepat';
                    $statusJadwalLabel = 'Lebih cepat dari target';
                } elseif ($selisihHari >= -3) {
                    $statusJadwal = 'sesuai_jadwal';
                    $statusJadwalLabel = 'Sesuai jadwal target';
                } else {
                    $statusJadwal = 'perlu_percepatan';
                    $statusJadwalLabel = 'Perlu percepatan (' . abs((int) $selisihHari) . ' hari melewati target)';
                }
            } else {
                $statusJadwal = 'sesuai_jadwal';
                $statusJadwalLabel = 'Berjalan aktif';
            }
        }

        return [
            'setting' => $setting,
            'total_penerima' => $totalPenerima,
            'target_sr' => $targetSr,
            'sr_selesai' => $srSelesai,
            'sr_progres' => $srProgres,
            'sr_belum' => $srBelum,
            'sisa_sr' => $sisaSr,
            'persen_sr' => $persenSr,
            'total_pipa_meter' => round($totalPipaMeter, 2),
            'target_pipa_meter' => $targetPipa,
            'persen_pipa' => $persenPipa,
            'total_sesi_pipa' => $totalSesiPipa,
            'total_kegiatan' => $totalKegiatan,
            'total_foto' => $totalFoto,
            'total_petugas_aktif' => $totalPetugasAktif,
            'hari_kerja_sr' => $hariKerjaSr,
            'rata_rata_sr_per_hari' => $rataRataSrPerHari,
            'estimasi_sisa_hari' => $estimasiSisaHari,
            'proyeksi_tanggal_selesai' => $proyeksiTanggalSelesai,
            'status_jadwal' => $statusJadwal,
            'status_jadwal_label' => $statusJadwalLabel,
            'terakhir_update' => $lastKegiatan?->created_at,
        ];
    }

    /**
     * Hitung Rekap HOK unik per tanggal per petugas + estimasi pembayaran upah.
     * Aturan emas: 1 petugas dengan >1 kegiatan pada tanggal sama = tetap 1 HOK.
     *
     * @return array{
     *   rows: Collection<int, array<string, mixed>>,
     *   grand_total_hok: int,
     *   grand_total_upah: int,
     *   grand_total_kegiatan: int,
     *   start_date: string,
     *   end_date: string
     * }
     */
    public function getHokRecap(?string $startDate = null, ?string $endDate = null): array
    {
        $setting = ProjectSetting::current();
        $start = $startDate ? Carbon::parse($startDate)->toDateString() : now()->startOfMonth()->toDateString();
        $end = $endDate ? Carbon::parse($endDate)->toDateString() : now()->endOfMonth()->toDateString();

        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        $petugasList = Petugas::query()
            ->orderByDesc('is_active')
            ->orderBy('nama')
            ->get();

        $records = AbsensiPetugas::query()
            ->with(['kegiatan:id,tanggal,jenis_pekerjaan,penerima_bantuan_id', 'kegiatan.penerimaBantuan:id,nama'])
            ->whereHas('kegiatan', function ($q) use ($start, $end) {
                $q->whereDate('tanggal', '>=', $start)
                    ->whereDate('tanggal', '<=', $end);
            })
            ->get();

        $groupedByPetugas = $records->groupBy('petugas_id');

        $rows = $petugasList->map(function (Petugas $petugas) use ($groupedByPetugas, $setting) {
            /** @var Collection<int, AbsensiPetugas> $items */
            $items = $groupedByPetugas->get($petugas->id, collect());

            // Kelompokkan per tanggal unik agar 2 kegiatan di 1 hari tetap dihitung 1 HOK
            $byDate = $items->groupBy(fn (AbsensiPetugas $ap) => $ap->kegiatan->tanggal->toDateString());

            $rincianHarian = $byDate->map(function (Collection $dayItems, string $tanggal) {
                // Ambil snapshot tarif harian (maksimum bila ada 2 entri pada tanggal sama)
                $upahHari = (int) $dayItems->max('upah_hok_snapshot');
                $kegiatanList = $dayItems->map(fn (AbsensiPetugas $ap) => [
                    'id' => $ap->kegiatan->id,
                    'jenis' => $ap->kegiatan->jenisLabel(),
                    'penerima' => $ap->kegiatan->penerimaBantuan?->nama,
                ])->values()->all();

                return [
                    'tanggal' => $tanggal,
                    'upah' => $upahHari,
                    'jumlah_kegiatan' => $dayItems->count(),
                    'kegiatan' => $kegiatanList,
                ];
            })->sortKeysDesc()->values();

            $jumlahHok = $rincianHarian->count();
            $estimasiUpah = (int) $rincianHarian->sum('upah');

            return [
                'petugas' => $petugas,
                'tarif_aktif' => $petugas->effectiveUpahHok($setting),
                'pakai_tarif_default' => $petugas->usesDefaultTarif(),
                'jumlah_hok' => $jumlahHok,
                'jumlah_kegiatan' => $items->count(),
                'estimasi_upah' => $estimasiUpah,
                'rincian_harian' => $rincianHarian,
            ];
        })->values();

        return [
            'rows' => $rows,
            'grand_total_hok' => (int) $rows->sum('jumlah_hok'),
            'grand_total_upah' => (int) $rows->sum('estimasi_upah'),
            'grand_total_kegiatan' => (int) $rows->sum('jumlah_kegiatan'),
            'start_date' => $start,
            'end_date' => $end,
        ];
    }

    /**
     * Perbarui snapshot HOK historis untuk petugas yang memakai tarif default.
     */
    public function updateHistoricalDefaultHok(int $newDefaultUpah, ?string $mulaiTanggal = null): int
    {
        $query = AbsensiPetugas::query()->where('pakai_tarif_default', true);

        if ($mulaiTanggal) {
            $query->whereHas('kegiatan', fn ($q) => $q->whereDate('tanggal', '>=', $mulaiTanggal));
        }

        return $query->update(['upah_hok_snapshot' => $newDefaultUpah]);
    }

    /**
     * Perbarui snapshot HOK historis untuk satu petugas tertentu.
     */
    public function updateHistoricalPetugasHok(
        Petugas $petugas,
        int $effectiveUpah,
        bool $usesDefault,
        ?string $mulaiTanggal = null
    ): int {
        $query = AbsensiPetugas::query()->where('petugas_id', $petugas->id);

        if ($mulaiTanggal) {
            $query->whereHas('kegiatan', fn ($q) => $q->whereDate('tanggal', '>=', $mulaiTanggal));
        }

        return $query->update([
            'upah_hok_snapshot' => $effectiveUpah,
            'pakai_tarif_default' => $usesDefault,
        ]);
    }
}
