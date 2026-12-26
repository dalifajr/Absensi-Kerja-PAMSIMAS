<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Models\AbsensiKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\ProjectSetting;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PekerjaanPenerimaController extends Controller
{
    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), ['penerima', 'pekerjaan'], true)
            ? (string) $request->query('tab')
            : 'penerima';
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $jenis = (string) $request->query('jenis', '');
        $periode = (string) $request->query('periode', '');
        $tanggal = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('tanggal', ''))
            ? (string) $request->query('tanggal')
            : '';
        $today = now()->toDateString();

        $penerimaQuery = PenerimaBantuan::query()
            ->with([
                'absensiKegiatan:id,penerima_bantuan_id,tahap_pekerjaan,tahapan_pekerjaan',
                'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
            ])
            ->withCount(['absensiKegiatan'])
            ->search($search);

        if (in_array($status, [PenerimaBantuan::STATUS_BELUM, PenerimaBantuan::STATUS_PROGRES, PenerimaBantuan::STATUS_SELESAI], true)) {
            $penerimaQuery->where('status', $status);
        }

        $penerimaList = $penerimaQuery
            ->orderByRaw("CASE status WHEN 'progres' THEN 0 WHEN 'belum' THEN 1 ELSE 2 END")
            ->orderBy('no_urut_pdf')
            ->orderBy('nama')
            ->paginate(25, ['*'], 'penerima_page')
            ->withQueryString();

        $pekerjaanQuery = AbsensiKegiatan::query()
            ->with(['penerimaBantuan:id,nama,status', 'petugas:id,nama', 'fotoKegiatan'])
            ->orderByDesc('tanggal')
            ->orderByRaw("CASE WHEN status_sesi = 'berjalan' THEN 0 ELSE 1 END")
            ->orderByDesc('id');

        if (in_array($jenis, [AbsensiKegiatan::JENIS_SR, AbsensiKegiatan::JENIS_PIPA], true)) {
            $pekerjaanQuery->where('jenis_pekerjaan', $jenis);
        }

        if ($tanggal !== '') {
            $pekerjaanQuery->whereDate('tanggal', $tanggal);
        } elseif ($periode === 'hari_ini') {
            $pekerjaanQuery->whereDate('tanggal', $today);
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

        // Hitung total harian sebenarnya untuk tanggal-tanggal yang tampil pada halaman ini (anti-potong paginasi)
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

        // Hitung progres kumulatif rumah SR untuk seluruh penerima yang muncul pada halaman tab Pekerjaan (tanpa N+1)
        $srPenerimaIdsOnPage = $pekerjaanList->getCollection()
            ->pluck('penerima_bantuan_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $srProgressMap = [];
        if (count($srPenerimaIdsOnPage) > 0) {
            $penerimaForProg = PenerimaBantuan::query()
                ->with([
                    'absensiKegiatan:id,penerima_bantuan_id,tahap_pekerjaan,tahapan_pekerjaan',
                    'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
                ])
                ->whereIn('id', $srPenerimaIdsOnPage)
                ->get(['id', 'status']);

            foreach ($penerimaForProg as $pItem) {
                $srProgressMap[(int) $pItem->id] = $pItem->srProgress();
            }
        }

        // Ringkasan Kerja Hari Ini (self-check petugas sebelum pulang)
        $todayLogs = AbsensiKegiatan::query()
            ->with(['petugas:id,nama'])
            ->withCount('fotoKegiatan')
            ->whereDate('tanggal', $today)
            ->get();

        $todayPetugasNames = $todayLogs
            ->flatMap(fn (AbsensiKegiatan $k) => $k->petugas->pluck('nama'))
            ->unique()
            ->sort()
            ->values()
            ->all();

        $todaySummary = [
            'total_sesi' => $todayLogs->count(),
            'berjalan' => $todayLogs->filter(fn (AbsensiKegiatan $k) => $k->isBerjalan())->count(),
            'selesai' => $todayLogs->filter(fn (AbsensiKegiatan $k) => $k->isSelesaiHariIni())->count(),
            'sr_count' => $todayLogs->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_SR)->count(),
            'pipa_meter' => round((float) $todayLogs->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_PIPA)->sum('panjang_pipa_meter'), 1),
            'foto_count' => (int) $todayLogs->sum('foto_kegiatan_count'),
            'petugas_names' => $todayPetugasNames,
        ];

        $counts = [
            'semua' => PenerimaBantuan::query()->count(),
            'belum' => PenerimaBantuan::query()->where('status', PenerimaBantuan::STATUS_BELUM)->count(),
            'progres' => PenerimaBantuan::query()->where('status', PenerimaBantuan::STATUS_PROGRES)->count(),
            'selesai' => PenerimaBantuan::query()->where('status', PenerimaBantuan::STATUS_SELESAI)->count(),
            'pekerjaan' => AbsensiKegiatan::query()->count(),
        ];

        return view('petugas.daftar.index', [
            'setting' => ProjectSetting::current(),
            'tab' => $tab,
            'search' => $search,
            'status' => $status,
            'jenis' => $jenis,
            'periode' => $periode,
            'tanggal' => $tanggal,
            'penerimaList' => $penerimaList,
            'pekerjaanList' => $pekerjaanList,
            'dailyTotalsByDate' => $dailyTotalsByDate,
            'srProgressMap' => $srProgressMap,
            'todaySummary' => $todaySummary,
            'counts' => $counts,
        ]);
    }

    public function showPenerima(PenerimaBantuan $penerima): View
    {
        $penerima->load([
            'absensiKegiatan.petugas:id,nama',
            'absensiKegiatan.fotoKegiatan',
        ]);

        $today = now()->toDateString();
        $activeTodaySession = $penerima->absensiKegiatan
            ->first(fn (AbsensiKegiatan $k) => $k->tanggal->toDateString() === $today && $k->isBerjalan());

        return view('petugas.daftar.show-penerima', [
            'setting' => ProjectSetting::current(),
            'penerima' => $penerima,
            'activeTodaySession' => $activeTodaySession,
        ]);
    }
}
