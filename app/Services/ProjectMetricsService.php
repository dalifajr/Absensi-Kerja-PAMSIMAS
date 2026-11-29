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

        $penerimaList = PenerimaBantuan::query()
            ->with([
                'absensiKegiatan:id,penerima_bantuan_id,tahap_pekerjaan,tahapan_pekerjaan',
                'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
            ])
            ->get(['id', 'status', 'tanggal_selesai']);

        $totalPenerima = $penerimaList->count();
        $srSelesai = $penerimaList->where('status', PenerimaBantuan::STATUS_SELESAI)->count();
        $srProgres = $penerimaList->where('status', PenerimaBantuan::STATUS_PROGRES)->count();
        $srBelum = max(0, $totalPenerima - $srSelesai - $srProgres);

        $targetSr = max(1, $setting->effectiveTargetSr($totalPenerima));
        $totalStagesPerSr = count(AbsensiKegiatan::TAHAP_SR);
        $targetTahapSr = $targetSr * $totalStagesPerSr;
        $totalTahapSrTercapai = $penerimaList->sum(fn (PenerimaBantuan $p) => $p->srProgress()['completed_count']);

        // Persentase SR berbasis pergerakan tahapan (lebih mencerminkan progres nyata harian)
        $persenSr = min(100, round(($totalTahapSrTercapai / max(1, $targetTahapSr)) * 100, 1));
        $persenSrSelesai = min(100, round(($srSelesai / $targetSr) * 100, 1));
        $sisaSr = max(0, $targetSr - $srSelesai);
        $sisaTahapSr = max(0, $targetTahapSr - $totalTahapSrTercapai);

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
        $sisaPipaMeter = ($targetPipa && $targetPipa > 0)
            ? max(0.0, round($targetPipa - $totalPipaMeter, 2))
            : 0.0;

        $totalKegiatan = AbsensiKegiatan::query()->count();
        $totalFoto = FotoKegiatan::query()->count();
        $totalPetugasAktif = Petugas::query()->aktif()->count();
        $lastKegiatan = AbsensiKegiatan::query()->orderByDesc('tanggal')->orderByDesc('id')->first();

        // 1. Kecepatan pergerakan persentase SR per hari kerja aktif SR
        $hariKerjaSr = (int) (AbsensiKegiatan::query()
            ->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_SR)
            ->selectRaw('COUNT(DISTINCT tanggal) as total_hari')
            ->value('total_hari') ?? 0);

        $kecepatanSrPersenPerHari = ($hariKerjaSr > 0 && $persenSr > 0)
            ? round($persenSr / $hariKerjaSr, 2)
            : 0.0;
        $kecepatanSrTahapPerHari = ($hariKerjaSr > 0 && $totalTahapSrTercapai > 0)
            ? round($totalTahapSrTercapai / $hariKerjaSr, 2)
            : 0.0;
        $rataRataSrPerHari = ($hariKerjaSr > 0 && $srSelesai > 0)
            ? round($srSelesai / $hariKerjaSr, 2)
            : round($kecepatanSrTahapPerHari / max(1, $totalStagesPerSr), 2);

        $estimasiSisaHariSr = null;
        if ($sisaTahapSr === 0 && $totalPenerima > 0) {
            $estimasiSisaHariSr = 0;
        } elseif ($kecepatanSrTahapPerHari > 0) {
            $estimasiSisaHariSr = (int) ceil($sisaTahapSr / $kecepatanSrTahapPerHari);
        }

        // 2. Kecepatan pergerakan pemasangan jalur pipa per hari kerja aktif Pipa
        $hariKerjaPipa = (int) (AbsensiKegiatan::query()
            ->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_PIPA)
            ->selectRaw('COUNT(DISTINCT tanggal) as total_hari')
            ->value('total_hari') ?? 0);

        $kecepatanPipaMeterPerHari = ($hariKerjaPipa > 0 && $totalPipaMeter > 0)
            ? round($totalPipaMeter / $hariKerjaPipa, 2)
            : 0.0;
        $kecepatanPipaPersenPerHari = ($hariKerjaPipa > 0 && $persenPipa !== null && $persenPipa > 0)
            ? round($persenPipa / $hariKerjaPipa, 2)
            : 0.0;

        $estimasiSisaHariPipa = null;
        if ($targetPipa && $targetPipa > 0) {
            if ($sisaPipaMeter <= 0) {
                $estimasiSisaHariPipa = 0;
            } elseif ($kecepatanPipaMeterPerHari > 0) {
                $estimasiSisaHariPipa = (int) ceil($sisaPipaMeter / $kecepatanPipaMeterPerHari);
            }
        }

        // 3. Gabungan estimasi sisa hari kerja (SR + Jalur Pipa)
        $estimasiSisaHari = null;
        $proyeksiTanggalSelesai = null;
        $statusJadwal = 'belum_cukup_data';
        $statusJadwalLabel = 'Menunggu data progres SR / Pipa';

        $srDoneAll = ($sisaTahapSr === 0 && $totalPenerima > 0);
        $pipaDoneAll = (! $targetPipa || $targetPipa <= 0 || $sisaPipaMeter <= 0);

        $sisaHariKalenderTarget = $setting->target_selesai
            ? (int) now()->copy()->startOfDay()->diffInDays($setting->target_selesai->copy()->startOfDay(), false)
            : null;

        if ($srDoneAll && $pipaDoneAll) {
            $estimasiSisaHari = 0;
            $maxSelesai = $penerimaList->max('tanggal_selesai');
            $proyeksiTanggalSelesai = $maxSelesai ? Carbon::parse($maxSelesai)->startOfDay() : now()->startOfDay();
            $statusJadwal = 'selesai';
            $statusJadwalLabel = 'Target Proyek Tercapai 100%';
        } elseif ($estimasiSisaHariSr !== null || $estimasiSisaHariPipa !== null) {
            $estimasiSisaHari = (int) (($estimasiSisaHariSr ?? 0) + ($estimasiSisaHariPipa ?? 0));
            $proyeksiTanggalSelesai = now()->copy()->startOfDay()->addDays($estimasiSisaHari);

            if ($setting->target_selesai) {
                $targetDate = $setting->target_selesai->copy()->startOfDay();
                $selisihHari = (int) $proyeksiTanggalSelesai->diffInDays($targetDate, false);
                if ($selisihHari > 3) {
                    $statusJadwal = 'lebih_cepat';
                    $statusJadwalLabel = 'Lebih cepat dari target';
                } elseif ($selisihHari >= -3) {
                    $statusJadwal = 'sesuai_jadwal';
                    $statusJadwalLabel = 'Sesuai jadwal target';
                } else {
                    $statusJadwal = 'perlu_percepatan';
                    $statusJadwalLabel = 'Perlu percepatan (' . abs($selisihHari) . ' hari melewati target)';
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
            'persen_sr_selesai' => $persenSrSelesai,
            'total_tahap_sr_tercapai' => $totalTahapSrTercapai,
            'target_tahap_sr' => $targetTahapSr,
            'total_pipa_meter' => round($totalPipaMeter, 2),
            'target_pipa_meter' => $targetPipa,
            'sisa_pipa_meter' => $sisaPipaMeter,
            'persen_pipa' => $persenPipa,
            'total_sesi_pipa' => $totalSesiPipa,
            'total_kegiatan' => $totalKegiatan,
            'total_foto' => $totalFoto,
            'total_petugas_aktif' => $totalPetugasAktif,
            'hari_kerja_sr' => $hariKerjaSr,
            'hari_kerja_pipa' => $hariKerjaPipa,
            'rata_rata_sr_per_hari' => $rataRataSrPerHari,
            'kecepatan_sr_persen_per_hari' => $kecepatanSrPersenPerHari,
            'kecepatan_sr_tahap_per_hari' => $kecepatanSrTahapPerHari,
            'estimasi_sisa_hari_sr' => $estimasiSisaHariSr,
            'kecepatan_pipa_meter_per_hari' => $kecepatanPipaMeterPerHari,
            'kecepatan_pipa_persen_per_hari' => $kecepatanPipaPersenPerHari,
            'estimasi_sisa_hari_pipa' => $estimasiSisaHariPipa,
            'estimasi_sisa_hari' => $estimasiSisaHari,
            'sisa_hari_kalender_target' => $sisaHariKalenderTarget,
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

        $dailyActivities = AbsensiKegiatan::query()
            ->with([
                'penerimaBantuan:id,no_urut_pdf,nama',
                'petugas:id,nama',
                'fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
            ])
            ->whereDate('tanggal', '>=', $start)
            ->whereDate('tanggal', '<=', $end)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get()
            ->map(function (AbsensiKegiatan $k) {
                $stages = $k->allTahap();
                $penerimaLabel = $k->penerimaBantuan
                    ? ($k->penerimaBantuan->no_urut_pdf ? '#' . $k->penerimaBantuan->no_urut_pdf . ' ' : '') . $k->penerimaBantuan->nama
                    : ($k->lokasi_titik ?: 'Jalur Pipa');

                return [
                    'id' => $k->id,
                    'tanggal' => $k->tanggal->toDateString(),
                    'jenis' => $k->jenisLabel(),
                    'is_sr' => $k->isSr(),
                    'target' => $penerimaLabel,
                    'lokasi' => $k->lokasi_titik ?: '-',
                    'tahapan' => $stages,
                    'panjang_pipa_meter' => $k->panjang_pipa_meter !== null ? (float) $k->panjang_pipa_meter : null,
                    'petugas_count' => $k->petugas->count(),
                    'petugas_names' => $k->petugas->pluck('nama')->values()->all(),
                    'jumlah_foto' => $k->fotoKegiatan->count(),
                    'catatan' => $k->detail_kegiatan,
                ];
            })->values();

        return [
            'rows' => $rows,
            'daily_activities' => $dailyActivities,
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
