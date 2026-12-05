<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbsensiKegiatan;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\Petugas;
use App\Models\ProjectSetting;
use App\Services\LocationNormalizerService;
use App\Services\PhotoWatermarkRepairService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AbsensiModerationController extends Controller
{
    public function index(Request $request): View
    {
        $jenis = (string) $request->query('jenis', '');
        $search = trim((string) $request->query('q', ''));
        $startDate = (string) $request->query('start_date', '');
        $endDate = (string) $request->query('end_date', '');
        $statusSesi = (string) $request->query('status_sesi', '');

        $query = AbsensiKegiatan::query()
            ->with(['penerimaBantuan:id,no_urut_pdf,nama,status', 'petugas:id,nama', 'fotoKegiatan'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        if (in_array($jenis, [AbsensiKegiatan::JENIS_SR, AbsensiKegiatan::JENIS_PIPA], true)) {
            $query->where('jenis_pekerjaan', $jenis);
        }

        if (in_array($statusSesi, [AbsensiKegiatan::SESI_BERJALAN, AbsensiKegiatan::SESI_SELESAI], true)) {
            $query->where('status_sesi', $statusSesi);
        }

        if ($startDate !== '') {
            $query->whereDate('tanggal', '>=', $startDate);
        }
        if ($endDate !== '') {
            $query->whereDate('tanggal', '<=', $endDate);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('lokasi_titik', 'like', "%{$search}%")
                    ->orWhere('detail_kegiatan', 'like', "%{$search}%")
                    ->orWhereHas('penerimaBantuan', fn ($pq) => $pq->where('nama', 'like', "%{$search}%"))
                    ->orWhereHas('petugas', fn ($pt) => $pt->where('nama', 'like', "%{$search}%"));
            });
        }

        $staleRunningCount = AbsensiKegiatan::query()
            ->where('status_sesi', AbsensiKegiatan::SESI_BERJALAN)
            ->whereDate('tanggal', '<', now()->toDateString())
            ->count();

        return view('admin.absensi.index', [
            'kegiatanList' => $query->paginate(20)->withQueryString(),
            'jenis' => $jenis,
            'search' => $search,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'statusSesi' => $statusSesi,
            'staleRunningCount' => $staleRunningCount,
        ]);
    }

    /**
     * Tutup massal seluruh sesi pekerjaan berstatus 'berjalan' dari tanggal sebelum hari ini.
     */
    public function closeStaleSessions(): RedirectResponse
    {
        $closed = AbsensiKegiatan::query()
            ->where('status_sesi', AbsensiKegiatan::SESI_BERJALAN)
            ->whereDate('tanggal', '<', now()->toDateString())
            ->update([
                'status_sesi' => AbsensiKegiatan::SESI_SELESAI,
                'selesai_at' => now(),
            ]);

        return back()->with(
            'success',
            $closed > 0
                ? "{$closed} sesi pekerjaan hari sebelumnya yang belum ditutup berhasil ditandai Selesai."
                : 'Tidak ada sesi hari sebelumnya yang perlu ditutup.'
        );
    }

    public function edit(AbsensiKegiatan $absensi): View
    {
        $absensi->load(['penerimaBantuan:id,no_urut_pdf,nama,status', 'petugas:id,nama,jabatan,is_active', 'fotoKegiatan']);

        $petugasList = Petugas::query()
            ->orderByDesc('is_active')
            ->orderBy('nama')
            ->get();

        $penerimaList = $absensi->isSr()
            ? PenerimaBantuan::query()
                ->orderByRaw('CASE WHEN no_urut_pdf IS NULL THEN 1 ELSE 0 END')
                ->orderBy('no_urut_pdf')
                ->orderBy('nama')
                ->get(['id', 'no_urut_pdf', 'nama', 'lokasi_titik'])
            : collect();

        return view('admin.absensi.edit', [
            'absensi' => $absensi,
            'petugasList' => $petugasList,
            'attachedPetugasIds' => $absensi->petugas->pluck('id')->all(),
            'penerimaList' => $penerimaList,
            'stageOptions' => AbsensiKegiatan::tahapOptions($absensi->jenis_pekerjaan),
        ]);
    }

    public function update(Request $request, AbsensiKegiatan $absensi): RedirectResponse
    {
        $allowedStages = AbsensiKegiatan::tahapOptions($absensi->jenis_pekerjaan);

        $validated = $request->validate([
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'petugas_ids' => ['required', 'array', 'min:1'],
            'petugas_ids.*' => ['integer', 'exists:petugas,id'],
            'penerima_bantuan_id' => $absensi->isSr()
                ? ['required', 'integer', 'exists:penerima_bantuan,id']
                : ['nullable'],
            'lokasi_titik' => ['nullable', 'string', 'max:255'],
            'panjang_pipa_meter' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'detail_kegiatan' => ['required', 'string', 'max:2000'],
            'status_sesi' => ['required', 'in:berjalan,selesai_hari_ini'],
            'photo_stages' => ['nullable', 'array'],
            'photo_stages.*' => ['required', 'string', 'in:' . implode(',', $allowedStages)],
        ], [
            'tanggal.before_or_equal' => 'Tanggal pekerjaan tidak boleh melebihi hari ini.',
            'petugas_ids.required' => 'Pilih minimal 1 petugas yang hadir.',
            'detail_kegiatan.required' => 'Catatan kegiatan tidak boleh kosong.',
            'photo_stages.*.in' => 'Salah satu pilihan tahap foto tidak valid.',
        ]);

        // Validasi ketat Serah Terima bila Admin mengubah salah satu foto SR ke tahap Serah Terima
        $photoStageMap = is_array($validated['photo_stages'] ?? null) ? $validated['photo_stages'] : [];
        $targetPenerimaId = $absensi->isSr() ? (int) $validated['penerima_bantuan_id'] : null;

        if ($absensi->isSr() && $targetPenerimaId && in_array('Serah Terima', $photoStageMap, true)) {
            $otherActivities = AbsensiKegiatan::query()
                ->with('fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan')
                ->where('penerima_bantuan_id', $targetPenerimaId)
                ->where('id', '!=', $absensi->id)
                ->get();

            $otherStages = $otherActivities->flatMap(fn (AbsensiKegiatan $k) => $k->allTahap())->all();
            $combined = array_unique(array_merge($otherStages, array_values($photoStageMap)));
            $missing = array_values(array_diff(array_slice(AbsensiKegiatan::TAHAP_SR, 0, 5), $combined));

            if (count($missing) > 0) {
                throw ValidationException::withMessages([
                    'photo_stages' => 'Tahap Serah Terima belum bisa dipilih karena tahap 1-5 belum lengkap. Kurang: ' . implode(', ', $missing) . '.',
                ]);
            }
        }

        $oldPenerimaId = $absensi->penerima_bantuan_id;
        $setting = ProjectSetting::current();
        $normalizer = app(LocationNormalizerService::class);

        DB::transaction(function () use ($absensi, $validated, $photoStageMap, $targetPenerimaId, $setting, $normalizer) {
            $absensi->update([
                'tanggal' => $validated['tanggal'],
                'penerima_bantuan_id' => $absensi->isSr() ? $targetPenerimaId : null,
                'lokasi_titik' => ! empty($validated['lokasi_titik'])
                    ? $normalizer->normalizeAddress($validated['lokasi_titik'], $setting)
                    : $absensi->lokasi_titik,
                'panjang_pipa_meter' => $absensi->isPipa() ? ($validated['panjang_pipa_meter'] ?? null) : null,
                'detail_kegiatan' => trim($validated['detail_kegiatan']),
                'status_sesi' => $validated['status_sesi'],
                'selesai_at' => $validated['status_sesi'] === AbsensiKegiatan::SESI_SELESAI
                    ? ($absensi->selesai_at ?? now())
                    : null,
            ]);

            // Sinkron petugas dengan mempertahankan snapshot tarif petugas lama
            $existingPivots = $absensi->absensiPetugas()->get()->keyBy('petugas_id');
            $petugasModels = Petugas::query()->whereIn('id', array_unique($validated['petugas_ids']))->get();
            $syncData = [];
            foreach ($petugasModels as $petugas) {
                $old = $existingPivots->get($petugas->id);
                $syncData[$petugas->id] = [
                    'upah_hok_snapshot' => $old ? (int) $old->upah_hok_snapshot : $petugas->effectiveUpahHok($setting),
                    'pakai_tarif_default' => $old ? (bool) $old->pakai_tarif_default : $petugas->usesDefaultTarif(),
                ];
            }
            $absensi->petugas()->sync($syncData);

            // Perbarui label tahap masing-masing foto bila diubah Admin
            foreach ($absensi->fotoKegiatan as $foto) {
                if (isset($photoStageMap[$foto->id])) {
                    $foto->update(['tahap_pekerjaan' => $photoStageMap[$foto->id]]);
                }
            }

            if ($absensi->fotoKegiatan()->exists()) {
                $absensi->syncTahapanFromPhotos();
            }
        });

        if ($oldPenerimaId) {
            $this->recalculatePenerimaStatus($oldPenerimaId);
        }
        if ($targetPenerimaId && $targetPenerimaId !== $oldPenerimaId) {
            $this->recalculatePenerimaStatus($targetPenerimaId);
        }

        return redirect()
            ->route('admin.absensi.index')
            ->with('success', 'Log absensi & pekerjaan berhasil diperbarui. Rekap HOK dan status progres telah disinkronkan.');
    }

    public function repairWatermarks(AbsensiKegiatan $absensi, PhotoWatermarkRepairService $repairService): RedirectResponse
    {
        @set_time_limit(180);
        $res = $repairService->repairBatch('all', false, $absensi->id);

        $msg = "Watermark {$res['photos_repaired']} foto pada laporan ini berhasil diperbarui dengan alamat bersih.";
        $redirect = back()->with('success', $msg);
        if ($res['photos_failed'] > 0) {
            $redirect->with('warning', "{$res['photos_failed']} foto gagal diproses.");
        }

        return $redirect;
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
        $kegiatan = $foto->kegiatan;
        $penerimaId = $kegiatan?->penerima_bantuan_id;

        Storage::disk('local')->delete($foto->file_path);
        Storage::disk('public')->delete($foto->file_path);
        $foto->delete();

        // Sinkronkan ulang daftar tahapan pada kegiatan dari foto yang tersisa (mencabut tahap yang fotonya dihapus!)
        if ($kegiatan) {
            $kegiatan->syncTahapanFromPhotos();
        }

        if ($penerimaId) {
            $this->recalculatePenerimaStatus($penerimaId);
        }

        return back()->with('success', 'Foto dokumentasi dihapus dan progres tahapan telah disinkronkan ulang.');
    }

    private function recalculatePenerimaStatus(int $penerimaId): void
    {
        $penerima = PenerimaBantuan::query()->find($penerimaId);
        $penerima?->syncStatusFromHistory();
    }
}
