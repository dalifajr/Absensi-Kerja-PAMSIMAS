<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbsensiKegiatan;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class AbsensiModerationController extends Controller
{
    public function index(Request $request): View
    {
        $jenis = (string) $request->query('jenis', '');
        $query = AbsensiKegiatan::query()
            ->with(['penerimaBantuan:id,nama,status', 'petugas:id,nama', 'fotoKegiatan'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        if (in_array($jenis, [AbsensiKegiatan::JENIS_SR, AbsensiKegiatan::JENIS_PIPA], true)) {
            $query->where('jenis_pekerjaan', $jenis);
        }

        return view('admin.absensi.index', [
            'kegiatanList' => $query->paginate(20)->withQueryString(),
            'jenis' => $jenis,
        ]);
    }

    public function destroy(AbsensiKegiatan $absensi): RedirectResponse
    {
        $penerimaId = $absensi->penerima_bantuan_id;

        foreach ($absensi->fotoKegiatan as $foto) {
            Storage::disk('local')->delete($foto->file_path);
            Storage::disk('public')->delete($foto->file_path);
        }

        $absensi->delete();

        // Hitung ulang status penerima manfaat jika kegiatan SR dihapus
        if ($penerimaId) {
            $this->recalculatePenerimaStatus($penerimaId);
        }

        return redirect()
            ->route('admin.absensi.index')
            ->with('success', 'Log absensi dan fotonya berhasil dihapus.');
    }

    public function destroyFoto(FotoKegiatan $foto): RedirectResponse
    {
        Storage::disk('local')->delete($foto->file_path);
        Storage::disk('public')->delete($foto->file_path);
        $foto->delete();

        return back()->with('success', 'Foto dokumentasi berhasil dihapus.');
    }

    private function recalculatePenerimaStatus(int $penerimaId): void
    {
        $penerima = PenerimaBantuan::query()->find($penerimaId);
        if (! $penerima) {
            return;
        }

        $latest = AbsensiKegiatan::query()
            ->where('penerima_bantuan_id', $penerimaId)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->first();

        if (! $latest) {
            $penerima->update([
                'status' => PenerimaBantuan::STATUS_BELUM,
                'tanggal_selesai' => null,
            ]);
            return;
        }

        $status = $latest->status_sr_hasil === PenerimaBantuan::STATUS_SELESAI
            ? PenerimaBantuan::STATUS_SELESAI
            : PenerimaBantuan::STATUS_PROGRES;

        $penerima->update([
            'status' => $status,
            'tanggal_selesai' => $status === PenerimaBantuan::STATUS_SELESAI ? $latest->tanggal->toDateString() : null,
        ]);
    }
}
