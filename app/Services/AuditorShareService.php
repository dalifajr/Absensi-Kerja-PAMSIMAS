<?php

namespace App\Services;

use App\Models\AbsensiKegiatan;
use App\Models\AuditorShareLink;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\ProjectSetting;
use Illuminate\Http\Request;

class AuditorShareService
{
    /**
     * Klasifikasikan seluruh sesi pekerjaan jalur pipa secara kronologis (tanggal ASC, id ASC)
     * terhadap target panjang pipa proyek (`target_pipa_meter`).
     *
     * Aturan:
     * - Sesi yang dimulai ketika kumulatif sebelumnya SUDAH >= target_pipa_meter -> kategori kelebihan (excess).
     * - Sesi yang melintasi batas target (kumulatif sebelum < target, sesudah >= target) -> tetap masuk target
     *   agar progres auditor mencapai 100%, dengan kontribusi tampilan dibatasi hingga batas target.
     *
     * @return array{
     *   target_pipa_meter: ?float,
     *   total_pipa_sessions: int,
     *   total_pipa_meter_raw: float,
     *   in_target_ids: array<int, int>,
     *   excess_ids: array<int, int>,
     *   excess_count: int,
     *   excess_meter: float,
     *   in_target_meter_capped: float,
     *   session_capped_meters: array<int, float>
     * }
     */
    public function classifyPipeSessions(?ProjectSetting $setting = null): array
    {
        $setting ??= ProjectSetting::current();
        $targetPipa = ($setting->target_pipa_meter !== null && (float) $setting->target_pipa_meter > 0)
            ? (float) $setting->target_pipa_meter
            : null;

        $pipeSessions = AbsensiKegiatan::query()
            ->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_PIPA)
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get(['id', 'tanggal', 'panjang_pipa_meter']);

        $inTargetIds = [];
        $excessIds = [];
        $sessionCappedMeters = [];
        $cumulative = 0.0;
        $totalRaw = 0.0;
        $excessMeter = 0.0;

        foreach ($pipeSessions as $session) {
            $meter = max(0.0, (float) ($session->panjang_pipa_meter ?? 0));
            $totalRaw += $meter;

            if ($targetPipa === null) {
                $inTargetIds[] = (int) $session->id;
                $sessionCappedMeters[(int) $session->id] = $meter;
                $cumulative += $meter;
                continue;
            }

            if ($cumulative >= $targetPipa) {
                $excessIds[] = (int) $session->id;
                $excessMeter += $meter;
                $cumulative += $meter;
                continue;
            }

            $inTargetIds[] = (int) $session->id;
            $remainingToTarget = max(0.0, $targetPipa - $cumulative);
            $cappedForSession = min($meter, $remainingToTarget);
            $sessionCappedMeters[(int) $session->id] = round($cappedForSession, 2);

            if ($meter > $remainingToTarget) {
                $excessMeter += ($meter - $remainingToTarget);
            }

            $cumulative += $meter;
        }

        $inTargetCapped = $targetPipa !== null
            ? round(min($totalRaw, $targetPipa), 2)
            : round($totalRaw, 2);

        return [
            'target_pipa_meter' => $targetPipa,
            'total_pipa_sessions' => $pipeSessions->count(),
            'total_pipa_meter_raw' => round($totalRaw, 2),
            'in_target_ids' => $inTargetIds,
            'excess_ids' => $excessIds,
            'excess_count' => count($excessIds),
            'excess_meter' => round($excessMeter, 2),
            'in_target_meter_capped' => $inTargetCapped,
            'session_capped_meters' => $sessionCappedMeters,
        ];
    }

    /**
     * Daftar ID sesi pekerjaan pipa yang HARUS disembunyikan untuk tautan auditor tertentu.
     *
     * @return array<int, int>
     */
    public function excludedActivityIds(AuditorShareLink $link, ?array $pipeClassification = null): array
    {
        if ($link->include_excess_pipa) {
            return [];
        }

        $pipeClassification ??= $this->classifyPipeSessions();

        return $pipeClassification['excess_ids'];
    }

    public function isActivityAllowed(AuditorShareLink $link, AbsensiKegiatan $activity): bool
    {
        if ($link->include_excess_pipa || $activity->isSr()) {
            return true;
        }

        $excluded = $this->excludedActivityIds($link);

        return ! in_array((int) $activity->id, $excluded, true);
    }

    public function isPhotoAllowed(AuditorShareLink $link, FotoKegiatan $foto): bool
    {
        $foto->loadMissing('kegiatan:id,jenis_pekerjaan');
        if (! $foto->kegiatan) {
            return false;
        }

        return $this->isActivityAllowed($link, $foto->kegiatan);
    }

    /**
     * Susun data laporan read-only khusus Auditor.
     * JAMINAN PRIVASI: tidak memuat petugas, daftar kehadiran, HOK, tarif upah, atau Dana HAMP.
     *
     * @return array<string, mixed>
     */
    public function buildReportData(AuditorShareLink $link, Request $request): array
    {
        $setting = ProjectSetting::current();
        $pipeClass = $this->classifyPipeSessions($setting);
        $excludedIds = $this->excludedActivityIds($link, $pipeClass);

        // 1. Ringkasan SR (tanpa petugas/HOK)
        $allPenerima = PenerimaBantuan::query()
            ->with([
                'absensiKegiatan:id,penerima_bantuan_id,tahap_pekerjaan,tahapan_pekerjaan',
                'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
            ])
            ->get(['id', 'status']);

        $totalPenerima = $allPenerima->count();
        $srSelesai = $allPenerima->where('status', PenerimaBantuan::STATUS_SELESAI)->count();
        $srProgres = $allPenerima->where('status', PenerimaBantuan::STATUS_PROGRES)->count();
        $srBelum = max(0, $totalPenerima - $srSelesai - $srProgres);

        $targetSr = max(1, $setting->effectiveTargetSr($totalPenerima));
        $totalStagesPerSr = count(AbsensiKegiatan::TAHAP_SR);
        $targetTahapSr = $targetSr * $totalStagesPerSr;
        $totalTahapSrTercapai = 0;
        $srProgressByPenerimaId = [];
        foreach ($allPenerima as $pItem) {
            $prog = $pItem->srProgress();
            $totalTahapSrTercapai += $prog['completed_count'];
            $srProgressByPenerimaId[(int) $pItem->id] = $prog;
        }
        $persenSr = min(100, round(($totalTahapSrTercapai / max(1, $targetTahapSr)) * 100, 1));

        // 2. Ringkasan Jalur Pipa (mengikuti opsi include_excess_pipa)
        $targetPipa = $pipeClass['target_pipa_meter'];
        $pipaMeterTampil = $link->include_excess_pipa
            ? $pipeClass['total_pipa_meter_raw']
            : $pipeClass['in_target_meter_capped'];
        $pipaSesiTampil = $link->include_excess_pipa
            ? $pipeClass['total_pipa_sessions']
            : count($pipeClass['in_target_ids']);
        $persenPipa = ($targetPipa && $targetPipa > 0)
            ? min(100, round(($pipaMeterTampil / $targetPipa) * 100, 1))
            : null;

        // 3. Total laporan & foto yang diizinkan
        $allowedActivitiesQuery = AbsensiKegiatan::query()
            ->when(count($excludedIds) > 0, fn ($q) => $q->whereNotIn('id', $excludedIds));
        $totalKegiatanAllowed = (clone $allowedActivitiesQuery)->count();
        $totalFotoAllowed = FotoKegiatan::query()
            ->when(
                count($excludedIds) > 0,
                fn ($q) => $q->whereNotIn('absensi_kegiatan_id', $excludedIds)
            )
            ->count();

        // 4. Navigasi 2 menu Auditor ('dashboard' | 'pekerjaan') & filter sub-tab
        $rawView = (string) $request->query('view', '');
        $hasWorkFilter = $request->hasAny(['tab', 'q', 'status', 'jenis', 'tanggal', 'penerima_page', 'pekerjaan_page']);
        $view = in_array($rawView, ['dashboard', 'pekerjaan'], true)
            ? $rawView
            : ($hasWorkFilter ? 'pekerjaan' : 'dashboard');

        $tab = in_array($request->query('tab'), ['penerima', 'pekerjaan'], true)
            ? (string) $request->query('tab')
            : 'penerima';
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $jenis = (string) $request->query('jenis', '');
        $tanggal = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('tanggal', ''))
            ? (string) $request->query('tanggal')
            : '';

        $penerimaQuery = PenerimaBantuan::query()
            ->with([
                'absensiKegiatan:id,penerima_bantuan_id,tahap_pekerjaan,tahapan_pekerjaan',
                'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
            ])
            ->search($search);

        if (in_array($status, [PenerimaBantuan::STATUS_BELUM, PenerimaBantuan::STATUS_PROGRES, PenerimaBantuan::STATUS_SELESAI], true)) {
            $penerimaQuery->where('status', $status);
        }

        $penerimaList = $penerimaQuery
            ->orderByRaw("CASE status WHEN 'selesai' THEN 0 WHEN 'progres' THEN 1 ELSE 2 END")
            ->orderBy('no_urut_pdf')
            ->orderBy('nama')
            ->paginate(25, ['*'], 'penerima_page')
            ->withQueryString();

        // Daftar pekerjaan TANPA relasi petugas!
        $pekerjaanQuery = AbsensiKegiatan::query()
            ->with([
                'penerimaBantuan:id,no_urut_pdf,nama,status',
                'fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan,file_path,created_at',
            ])
            ->when(count($excludedIds) > 0, fn ($q) => $q->whereNotIn('id', $excludedIds))
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        if (in_array($jenis, [AbsensiKegiatan::JENIS_SR, AbsensiKegiatan::JENIS_PIPA], true)) {
            $pekerjaanQuery->where('jenis_pekerjaan', $jenis);
        }

        if ($tanggal !== '') {
            $pekerjaanQuery->whereDate('tanggal', $tanggal);
        }

        if ($search !== '') {
            $pekerjaanQuery->where(function ($q) use ($search) {
                $q->where('detail_kegiatan', 'like', "%{$search}%")
                    ->orWhere('lokasi_titik', 'like', "%{$search}%")
                    ->orWhereHas('penerimaBantuan', fn ($pq) => $pq->where('nama', 'like', "%{$search}%"));
            });
        }

        $pekerjaanList = (clone $pekerjaanQuery)
            ->paginate(20, ['*'], 'pekerjaan_page')
            ->withQueryString();

        // Hitung total kegiatan & foto harian sebenarnya untuk tanggal-tanggal yang tampil pada halaman ini (anti-potong paginasi)
        $datesOnPage = $pekerjaanList->getCollection()
            ->map(fn (AbsensiKegiatan $k) => $k->tanggal->toDateString())
            ->unique()
            ->values()
            ->all();

        $dailyTotalsByDate = [];
        if (count($datesOnPage) > 0) {
            $dayRows = (clone $pekerjaanQuery)
                ->setEagerLoads([])
                ->reorder()
                ->where(function ($q) use ($datesOnPage) {
                    foreach ($datesOnPage as $d) {
                        $q->orWhereDate('tanggal', $d);
                    }
                })
                ->withCount('fotoKegiatan')
                ->get(['id', 'tanggal', 'jenis_pekerjaan']);

            foreach ($dayRows->groupBy(fn (AbsensiKegiatan $k) => $k->tanggal->toDateString()) as $dKey => $items) {
                $dailyTotalsByDate[$dKey] = [
                    'sr' => $items->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_SR)->count(),
                    'pipa' => $items->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_PIPA)->count(),
                    'foto' => (int) $items->sum('foto_kegiatan_count'),
                    'total' => $items->count(),
                ];
            }
        }

        return [
            'setting' => $setting,
            'summary' => [
                'total_penerima' => $totalPenerima,
                'target_sr' => $targetSr,
                'sr_selesai' => $srSelesai,
                'sr_progres' => $srProgres,
                'sr_belum' => $srBelum,
                'total_tahap_sr_tercapai' => $totalTahapSrTercapai,
                'target_tahap_sr' => $targetTahapSr,
                'persen_sr' => $persenSr,
                'pipa_meter' => $pipaMeterTampil,
                'target_pipa_meter' => $targetPipa,
                'persen_pipa' => $persenPipa,
                'pipa_sesi' => $pipaSesiTampil,
                'total_kegiatan' => $totalKegiatanAllowed,
                'total_foto' => $totalFotoAllowed,
            ],
            'pipeCappedMeters' => $pipeClass['session_capped_meters'],
            'srProgressByPenerimaId' => $srProgressByPenerimaId,
            'dailyTotalsByDate' => $dailyTotalsByDate,
            'view' => $view,
            'tab' => $tab,
            'search' => $search,
            'status' => $status,
            'jenis' => $jenis,
            'tanggal' => $tanggal,
            'penerimaList' => $penerimaList,
            'pekerjaanList' => $pekerjaanList,
        ];
    }
}
