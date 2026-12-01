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
        $maxKegiatanUpdated = AbsensiKegiatan::query()->max('updated_at');
        $maxFotoCreated = FotoKegiatan::query()->max('created_at');
        $latestTimestamps = array_filter([
            $maxKegiatanUpdated ? Carbon::parse((string) $maxKegiatanUpdated) : null,
            $maxFotoCreated ? Carbon::parse((string) $maxFotoCreated) : null,
        ]);
        $terakhirUpdate = count($latestTimestamps) > 0
            ? collect($latestTimestamps)->sortDesc()->first()
            : null;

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
            'terakhir_update' => $terakhirUpdate,
        ];
    }

    /**
     * Selesaikan rentang tanggal filter Rekap HOK & PDF dari parameter preset atau tanggal kustom.
     * Default tanpa parameter adalah "semua" agar pekerjaan susulan lintas bulan langsung terlihat.
     *
     * @return array{start_date: string, end_date: string, active_preset: string}
     */
    public function resolveRecapDateRange(?string $preset, ?string $startDate, ?string $endDate): array
    {
        $preset = trim((string) $preset);

        if ($preset === 'bulan_ini') {
            return [
                'start_date' => now()->startOfMonth()->toDateString(),
                'end_date' => now()->endOfMonth()->toDateString(),
                'active_preset' => 'bulan_ini',
            ];
        }

        if ($preset === 'bulan_lalu') {
            $prevMonth = now()->subMonthNoOverflow();

            return [
                'start_date' => $prevMonth->copy()->startOfMonth()->toDateString(),
                'end_date' => $prevMonth->copy()->endOfMonth()->toDateString(),
                'active_preset' => 'bulan_lalu',
            ];
        }

        if ($preset === 'minggu') {
            return [
                'start_date' => now()->startOfWeek()->toDateString(),
                'end_date' => now()->endOfWeek()->toDateString(),
                'active_preset' => 'minggu',
            ];
        }

        if ($preset === 'semua') {
            [$allStart, $allEnd] = $this->resolveAllPeriodRange();

            return [
                'start_date' => $allStart,
                'end_date' => $allEnd,
                'active_preset' => 'semua',
            ];
        }

        if (filled($startDate) || filled($endDate)) {
            $start = filled($startDate) ? Carbon::parse((string) $startDate)->toDateString() : now()->startOfMonth()->toDateString();
            $end = filled($endDate) ? Carbon::parse((string) $endDate)->toDateString() : now()->endOfMonth()->toDateString();

            return [
                'start_date' => $start,
                'end_date' => $end,
                'active_preset' => 'custom',
            ];
        }

        [$allStart, $allEnd] = $this->resolveAllPeriodRange();

        return [
            'start_date' => $allStart,
            'end_date' => $allEnd,
            'active_preset' => 'semua',
        ];
    }

    /**
     * Tentukan rentang tanggal "Semua Periode" yang pasti mencakup seluruh absensi SR maupun Jalur Pipa
     * (termasuk laporan yang diinput dengan tanggal sebelum tanggal_mulai proyek).
     *
     * @return array{0: string, 1: string}
     */
    public function resolveAllPeriodRange(?ProjectSetting $setting = null): array
    {
        $setting ??= ProjectSetting::current();

        $minActivity = AbsensiKegiatan::query()->min('tanggal');
        $maxActivity = AbsensiKegiatan::query()->max('tanggal');

        $candidatesStart = array_filter([
            $setting->tanggal_mulai?->toDateString(),
            $minActivity ? Carbon::parse((string) $minActivity)->toDateString() : null,
            now()->startOfMonth()->toDateString(),
        ]);

        $candidatesEnd = array_filter([
            now()->endOfMonth()->toDateString(),
            $maxActivity ? Carbon::parse((string) $maxActivity)->toDateString() : null,
        ]);

        $start = min($candidatesStart);
        $end = max($candidatesEnd);

        return [$start, $end];
    }

    /**
     * Hitung Rekap HOK unik per tanggal (atau per jenis per tanggal sesuai pengaturan) + estimasi pembayaran upah.
     * Mencakup seluruh pekerjaan Pemasangan SR maupun Pemasangan Jalur Pipa (galian pipa).
     *
     * @return array<string, mixed>
     */
    public function getHokRecap(?string $startDate = null, ?string $endDate = null, string $jenis = 'semua'): array
    {
        $setting = ProjectSetting::current();
        $start = $startDate ? Carbon::parse($startDate)->toDateString() : now()->startOfMonth()->toDateString();
        $end = $endDate ? Carbon::parse($endDate)->toDateString() : now()->endOfMonth()->toDateString();
        $jenis = in_array($jenis, ['semua', AbsensiKegiatan::JENIS_SR, AbsensiKegiatan::JENIS_PIPA], true)
            ? $jenis
            : 'semua';
        $hokMode = $setting->effectiveHokMode();

        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        $petugasList = Petugas::query()
            ->orderByDesc('is_active')
            ->orderBy('nama')
            ->get();

        $records = AbsensiPetugas::query()
            ->with(['kegiatan:id,tanggal,jenis_pekerjaan,penerima_bantuan_id', 'kegiatan.penerimaBantuan:id,nama'])
            ->whereHas('kegiatan', function ($q) use ($start, $end, $jenis) {
                $q->whereDate('tanggal', '>=', $start)
                    ->whereDate('tanggal', '<=', $end);
                if ($jenis !== 'semua') {
                    $q->where('jenis_pekerjaan', $jenis);
                }
            })
            ->get();

        $groupedByPetugas = $records->groupBy('petugas_id');

        $rows = $petugasList->map(function (Petugas $petugas) use ($groupedByPetugas, $setting, $hokMode) {
            /** @var Collection<int, AbsensiPetugas> $items */
            $items = $groupedByPetugas->get($petugas->id, collect());

            $srItems = $items->filter(fn (AbsensiPetugas $ap) => $ap->kegiatan && $ap->kegiatan->isSr());
            $pipaItems = $items->filter(fn (AbsensiPetugas $ap) => $ap->kegiatan && $ap->kegiatan->isPipa());

            $hariSr = $srItems->map(fn (AbsensiPetugas $ap) => $ap->kegiatan->tanggal->toDateString())->unique()->count();
            $hariPipa = $pipaItems->map(fn (AbsensiPetugas $ap) => $ap->kegiatan->tanggal->toDateString())->unique()->count();

            // Kelompokkan sesuai hok_mode:
            // - per_hari (default): 1 tanggal unik = 1 HOK (meski ada SR + Pipa pada tanggal yang sama)
            // - per_jenis_per_hari: SR dan Jalur Pipa pada tanggal sama dihitung masing-masing 1 HOK
            $bySlot = $items
                ->filter(fn (AbsensiPetugas $ap) => $ap->kegiatan !== null)
                ->groupBy(function (AbsensiPetugas $ap) use ($hokMode) {
                    $tgl = $ap->kegiatan->tanggal->toDateString();

                    return $hokMode === ProjectSetting::HOK_MODE_PER_JENIS
                        ? $tgl . '|' . $ap->kegiatan->jenis_pekerjaan
                        : $tgl;
                });

            $rincianHarian = $bySlot->map(function (Collection $slotItems, string $slotKey) {
                $parts = explode('|', $slotKey);
                $tanggal = $parts[0];
                $jenisKey = $parts[1] ?? null;

                // Ambil snapshot tarif harian (maksimum bila ada >1 entri pada slot sama)
                $upahHari = (int) $slotItems->max('upah_hok_snapshot');
                $kegiatanList = $slotItems->map(fn (AbsensiPetugas $ap) => [
                    'id' => $ap->kegiatan->id,
                    'jenis' => $ap->kegiatan->jenisLabel(),
                    'jenis_kode' => $ap->kegiatan->jenis_pekerjaan,
                    'penerima' => $ap->kegiatan->penerimaBantuan?->nama,
                ])->values()->all();

                return [
                    'tanggal' => $tanggal,
                    'jenis_key' => $jenisKey,
                    'upah' => $upahHari,
                    'jumlah_kegiatan' => $slotItems->count(),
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
                'hari_sr' => $hariSr,
                'hari_pipa' => $hariPipa,
                'jumlah_kegiatan' => $items->count(),
                'jumlah_kegiatan_sr' => $srItems->count(),
                'jumlah_kegiatan_pipa' => $pipaItems->count(),
                'estimasi_upah' => $estimasiUpah,
                'rincian_harian' => $rincianHarian,
            ];
        })->values();

        $dailyQuery = AbsensiKegiatan::query()
            ->with([
                'penerimaBantuan:id,no_urut_pdf,nama',
                'petugas:id,nama',
                'fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
            ])
            ->whereDate('tanggal', '>=', $start)
            ->whereDate('tanggal', '<=', $end)
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        if ($jenis !== 'semua') {
            $dailyQuery->where('jenis_pekerjaan', $jenis);
        }

        $dailyActivities = $dailyQuery->get()
            ->map(function (AbsensiKegiatan $k) {
                $stages = $k->allTahap();
                $penerimaLabel = $k->penerimaBantuan
                    ? ($k->penerimaBantuan->no_urut_pdf ? '#' . $k->penerimaBantuan->no_urut_pdf . ' ' : '') . $k->penerimaBantuan->nama
                    : ($k->lokasi_titik ?: 'Jalur Pipa');

                return [
                    'id' => $k->id,
                    'tanggal' => $k->tanggal->toDateString(),
                    'jenis' => $k->jenisLabel(),
                    'jenis_kode' => $k->jenis_pekerjaan,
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

        // Hitung jumlah kegiatan di luar rentang tanggal filter saat ini agar pengguna sadar bila ada data di bulan/tanggal lain
        $outsideQuery = AbsensiKegiatan::query()
            ->where(function ($q) use ($start, $end) {
                $q->whereDate('tanggal', '<', $start)
                    ->orWhereDate('tanggal', '>', $end);
            });
        if ($jenis !== 'semua') {
            $outsideQuery->where('jenis_pekerjaan', $jenis);
        }
        $outsideRangeCount = $outsideQuery->count();

        return [
            'rows' => $rows,
            'daily_activities' => $dailyActivities,
            'grand_total_hok' => (int) $rows->sum('jumlah_hok'),
            'grand_total_upah' => (int) $rows->sum('estimasi_upah'),
            'grand_total_kegiatan' => (int) $rows->sum('jumlah_kegiatan'),
            'total_kegiatan_sr' => $dailyActivities->where('is_sr', true)->count(),
            'total_kegiatan_pipa' => $dailyActivities->where('is_sr', false)->count(),
            'outside_range_count' => $outsideRangeCount,
            'hok_mode' => $hokMode,
            'jenis' => $jenis,
            'start_date' => $start,
            'end_date' => $end,
        ];
    }

    /**
     * Hitung Kuota HOK Otomatis, Kapasitas Hari Kerja Tim, dan Kontrol Serapan Anggaran dari Dana Program HAMP.
     * Hanya digunakan pada Panel Admin dan PDF LPJ Admin.
     *
     * @param  array<string, mixed>|null  $dashboardMetrics
     * @return array<string, mixed>
     */
    public function getHokBudgetSummary(?array $dashboardMetrics = null): array
    {
        $setting = ProjectSetting::current();
        $dashboardMetrics ??= $this->getDashboardMetrics();

        [$allStart, $allEnd] = $this->resolveAllPeriodRange($setting);
        $rekapAll = $this->getHokRecap($allStart, $allEnd, 'semua');

        $activePetugas = Petugas::query()->aktif()->get();
        $activeCount = $activePetugas->count();
        $tarifDefault = max(0, (int) $setting->default_upah_hok);
        $totalTarifHarianTim = (int) $activePetugas->sum(fn (Petugas $p) => $p->effectiveUpahHok($setting));
        $rataTarifTim = $activeCount > 0
            ? (int) round($totalTarifHarianTim / $activeCount)
            : $tarifDefault;

        $paguHok = $setting->effectivePaguHok();
        $danaProgram = $setting->dana_program_hamp !== null ? (int) $setting->dana_program_hamp : null;
        $isConfigured = $paguHok !== null && $paguHok > 0;
        $isPaguManual = $setting->pagu_dana_hok_manual !== null && $setting->pagu_dana_hok_manual > 0;
        $alokasiNonHok = ($danaProgram !== null && $paguHok !== null)
            ? max(0, $danaProgram - $paguHok)
            : null;

        $kuotaStandar = ($isConfigured && $tarifDefault > 0) ? (int) floor($paguHok / $tarifDefault) : null;
        $kuotaRealistis = ($isConfigured && $rataTarifTim > 0) ? (int) floor($paguHok / $rataTarifTim) : null;
        $estimasiHariTim = ($isConfigured && $totalTarifHarianTim > 0) ? (int) floor($paguHok / $totalTarifHarianTim) : null;

        $targetSr = max(1, (int) ($dashboardMetrics['target_sr'] ?? 1));
        $hokPerSr = $kuotaRealistis !== null ? round($kuotaRealistis / $targetSr, 1) : null;
        $biayaHokPerSr = $isConfigured ? (int) round($paguHok / $targetSr) : null;

        $realisasiUpah = (int) $rekapAll['grand_total_upah'];
        $realisasiHok = (int) $rekapAll['grand_total_hok'];
        $sisaDanaHok = $isConfigured ? ($paguHok - $realisasiUpah) : null;
        $persenSerapan = $isConfigured ? round(($realisasiUpah / $paguHok) * 100, 1) : null;
        $sisaKuotaHok = ($sisaDanaHok !== null && $rataTarifTim > 0)
            ? (int) floor(max(0, $sisaDanaHok) / $rataTarifTim)
            : null;

        $persenProgresSr = (float) ($dashboardMetrics['persen_sr'] ?? 0);
        $burnRateWarning = $persenSerapan !== null && ($persenSerapan - $persenProgresSr) > 20.0;

        $statusAnggaran = 'belum_diatur';
        $statusAnggaranLabel = 'Dana Program HAMP belum diisi';

        if ($isConfigured) {
            if ($realisasiUpah > $paguHok) {
                $statusAnggaran = 'overbudget';
                $statusAnggaranLabel = 'Melebihi Pagu HOK';
            } elseif ($persenSerapan >= 80.0 || $burnRateWarning) {
                $statusAnggaran = 'waspada';
                $statusAnggaranLabel = $burnRateWarning
                    ? 'Waspada: Serapan HOK lebih cepat dari progres SR'
                    : 'Waspada: Serapan mendekati pagu';
            } else {
                $statusAnggaran = 'aman';
                $statusAnggaranLabel = 'Aman sesuai pagu HOK';
            }
        }

        return [
            'is_configured' => $isConfigured,
            'dana_program_hamp' => $danaProgram,
            'persen_alokasi_hok' => $setting->effectivePersenHok(),
            'is_pagu_manual' => $isPaguManual,
            'pagu_dana_hok' => $paguHok,
            'alokasi_non_hok' => $alokasiNonHok,
            'tarif_default' => $tarifDefault,
            'jumlah_petugas_aktif' => $activeCount,
            'total_tarif_harian_tim' => $totalTarifHarianTim,
            'rata_tarif_tim' => $rataTarifTim,
            'kuota_hok_standar' => $kuotaStandar,
            'kuota_hok_realistis' => $kuotaRealistis,
            'estimasi_hari_tim_penuh' => $estimasiHariTim,
            'target_sr' => $targetSr,
            'hok_per_sr' => $hokPerSr,
            'biaya_hok_per_sr' => $biayaHokPerSr,
            'realisasi_hok_total' => $realisasiHok,
            'realisasi_upah_total' => $realisasiUpah,
            'realisasi_kegiatan_sr' => (int) $rekapAll['total_kegiatan_sr'],
            'realisasi_kegiatan_pipa' => (int) $rekapAll['total_kegiatan_pipa'],
            'sisa_dana_hok' => $sisaDanaHok,
            'persen_serapan' => $persenSerapan,
            'sisa_kuota_hok' => $sisaKuotaHok,
            'persen_progres_sr' => $persenProgresSr,
            'burn_rate_warning' => $burnRateWarning,
            'status_anggaran' => $statusAnggaran,
            'status_anggaran_label' => $statusAnggaranLabel,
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
