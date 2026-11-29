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
            ->orderByDesc('id');

        if (in_array($jenis, [AbsensiKegiatan::JENIS_SR, AbsensiKegiatan::JENIS_PIPA], true)) {
            $pekerjaanQuery->where('jenis_pekerjaan', $jenis);
        }

        if ($search !== '') {
            $pekerjaanQuery->where(function ($q) use ($search) {
                $q->where('detail_kegiatan', 'like', "%{$search}%")
                    ->orWhere('lokasi_titik', 'like', "%{$search}%")
                    ->orWhereHas('penerimaBantuan', fn ($pq) => $pq->where('nama', 'like', "%{$search}%"));
            });
        }

        $pekerjaanList = $pekerjaanQuery
            ->paginate(15, ['*'], 'pekerjaan_page')
            ->withQueryString();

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
            'penerimaList' => $penerimaList,
            'pekerjaanList' => $pekerjaanList,
            'counts' => $counts,
        ]);
    }

    public function showPenerima(PenerimaBantuan $penerima): View
    {
        $penerima->load([
            'absensiKegiatan.petugas:id,nama',
            'absensiKegiatan.fotoKegiatan',
        ]);

        return view('petugas.daftar.show-penerima', [
            'setting' => ProjectSetting::current(),
            'penerima' => $penerima,
        ]);
    }
}
