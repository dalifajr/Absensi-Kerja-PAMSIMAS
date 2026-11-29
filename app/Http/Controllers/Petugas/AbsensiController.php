<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Models\AbsensiKegiatan;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\Petugas;
use App\Models\ProjectSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AbsensiController extends Controller
{
    public function create(Request $request): View
    {
        $setting = ProjectSetting::current();
        $petugasList = Petugas::query()
            ->aktif()
            ->orderBy('nama')
            ->get();

        $penerimaList = PenerimaBantuan::query()
            ->with(['absensiKegiatan:id,penerima_bantuan_id,tahap_pekerjaan'])
            ->orderByRaw("CASE status WHEN 'progres' THEN 0 WHEN 'belum' THEN 1 ELSE 2 END")
            ->orderBy('no_urut_pdf')
            ->orderBy('nama')
            ->get(['id', 'no_urut_pdf', 'id_cpm', 'nama', 'desa', 'kecamatan', 'lokasi_titik', 'status']);

        $penerimaPayload = $penerimaList->map(function (PenerimaBantuan $p) {
            $prog = $p->srProgress();

            return [
                'id' => $p->id,
                'no_urut' => $p->no_urut_pdf,
                'masked_id' => $p->maskedIdCpm(),
                'nama' => $p->nama,
                'desa' => $p->desa,
                'kecamatan' => $p->kecamatan,
                'lokasi_titik' => $p->lokasi_titik ?? '',
                'status' => $p->status,
                'status_label' => $p->statusLabel(),
                'completed_tahap' => $prog['completed'],
                'progress_count' => $prog['completed_count'],
                'progress_total' => $prog['total'],
                'progress_percent' => $prog['percent'],
            ];
        })->values()->all();

        return view('petugas.absensi.create', [
            'setting' => $setting,
            'petugasList' => $petugasList,
            'penerimaPayload' => $penerimaPayload,
            'tahapSrOptions' => AbsensiKegiatan::TAHAP_SR,
            'tahapPipaOptions' => AbsensiKegiatan::TAHAP_PIPA,
            'preselectedPenerimaId' => $request->integer('penerima_id') ?: null,
            'idempotencyKey' => (string) Str::uuid(),
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $jenisInput = (string) $request->input('jenis_pekerjaan', 'sr');
        $allowedTahap = AbsensiKegiatan::tahapOptions($jenisInput);

        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:64'],
            'tanggal' => ['required', 'date'],
            'petugas_ids' => ['required', 'array', 'min:1'],
            'petugas_ids.*' => ['integer', 'exists:petugas,id'],
            'jenis_pekerjaan' => ['required', 'in:sr,pipa'],
            'tahap_pekerjaan' => ['required', 'string', 'in:' . implode(',', $allowedTahap)],
            'penerima_bantuan_id' => ['required_if:jenis_pekerjaan,sr', 'nullable', 'integer', 'exists:penerima_bantuan,id'],
            'status_sr_hasil' => ['required_if:jenis_pekerjaan,sr', 'nullable', 'in:progres,selesai'],
            'lokasi_titik' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'panjang_pipa_meter' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'detail_kegiatan' => ['nullable', 'string', 'max:2000'],
            'photos' => ['nullable', 'array', 'max:20'],
            'photos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ], [
            'petugas_ids.required' => 'Pilih minimal satu petugas yang hadir.',
            'petugas_ids.min' => 'Pilih minimal satu petugas yang hadir.',
            'tahap_pekerjaan.required' => 'Pilih detail/tahap pekerjaan terlebih dahulu.',
            'tahap_pekerjaan.in' => 'Pilihan detail pekerjaan tidak sesuai dengan jenis pekerjaan.',
            'penerima_bantuan_id.required_if' => 'Pilih nama penerima manfaat untuk pekerjaan Pemasangan SR.',
            'status_sr_hasil.required_if' => 'Pilih status hasil pemasangan SR (Progres atau Selesai).',
            'photos.*.image' => 'Setiap file dokumentasi harus berupa gambar.',
            'photos.*.max' => 'Ukuran maksimal per foto adalah 8 MB.',
        ]);

        // Cegah double-submit akibat sinyal lemot di lapangan
        $existing = AbsensiKegiatan::query()
            ->where('idempotency_key', $validated['idempotency_key'])
            ->first();

        if ($existing) {
            return $this->respondSuccess($request, $existing, 'Absensi ini sudah tersimpan sebelumnya (mencegah duplikasi).');
        }

        $setting = ProjectSetting::current();
        $photoFiles = $request->file('photos', []);
        $photoCount = is_array($photoFiles) ? count($photoFiles) : 0;

        $kegiatan = DB::transaction(function () use ($validated, $setting, $photoFiles) {
            $lokasiTitik = ! empty($validated['lokasi_titik'])
                ? trim($validated['lokasi_titik'])
                : ($setting->desa_default . ', ' . $setting->kecamatan_default);

            $detailText = trim((string) ($validated['detail_kegiatan'] ?? ''));
            if ($detailText === '') {
                $detailText = $validated['tahap_pekerjaan'];
            }

            $kegiatan = AbsensiKegiatan::query()->create([
                'idempotency_key' => $validated['idempotency_key'],
                'tanggal' => $validated['tanggal'],
                'jenis_pekerjaan' => $validated['jenis_pekerjaan'],
                'tahap_pekerjaan' => $validated['tahap_pekerjaan'],
                'penerima_bantuan_id' => $validated['jenis_pekerjaan'] === AbsensiKegiatan::JENIS_SR
                    ? $validated['penerima_bantuan_id']
                    : null,
                'lokasi_titik' => $lokasiTitik,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'panjang_pipa_meter' => $validated['jenis_pekerjaan'] === AbsensiKegiatan::JENIS_PIPA
                    ? ($validated['panjang_pipa_meter'] ?? null)
                    : null,
                'detail_kegiatan' => $detailText,
                'status_sr_hasil' => $validated['jenis_pekerjaan'] === AbsensiKegiatan::JENIS_SR
                    ? $validated['status_sr_hasil']
                    : null,
            ]);

            // Simpan kehadiran tiap petugas + snapshot tarif HOK saat ini
            $petugasModels = Petugas::query()
                ->whereIn('id', array_unique($validated['petugas_ids']))
                ->get();

            $pivotData = [];
            foreach ($petugasModels as $petugas) {
                $pivotData[$petugas->id] = [
                    'upah_hok_snapshot' => $petugas->effectiveUpahHok($setting),
                    'pakai_tarif_default' => $petugas->usesDefaultTarif(),
                ];
            }
            $kegiatan->petugas()->attach($pivotData);

            // Update status & lokasi penerima manfaat jika Pemasangan SR
            if ($kegiatan->isSr() && $kegiatan->penerima_bantuan_id) {
                $penerima = PenerimaBantuan::query()->find($kegiatan->penerima_bantuan_id);
                if ($penerima) {
                    $updateData = [
                        'status' => $validated['status_sr_hasil'],
                        'tanggal_selesai' => $validated['status_sr_hasil'] === PenerimaBantuan::STATUS_SELESAI
                            ? $validated['tanggal']
                            : null,
                    ];
                    if (! empty($validated['lokasi_titik'])) {
                        $updateData['lokasi_titik'] = trim($validated['lokasi_titik']);
                    }
                    $penerima->update($updateData);
                }
            }

            // Simpan foto dokumentasi pada disk private agar hanya bisa diakses via route terproteksi PIN
            if (is_array($photoFiles)) {
                $folder = 'kegiatan/' . now()->format('Y/m');
                foreach ($photoFiles as $file) {
                    if (! $file || ! $file->isValid()) {
                        continue;
                    }
                    $path = $file->store($folder, 'local');
                    FotoKegiatan::query()->create([
                        'absensi_kegiatan_id' => $kegiatan->id,
                        'file_path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'ukuran_kb' => (int) ceil(($file->getSize() ?: 0) / 1024),
                        'has_watermark' => true,
                    ]);
                }
            }

            return $kegiatan;
        });

        $message = 'Absensi dan dokumentasi pekerjaan berhasil disimpan.';
        $warning = null;

        if ($kegiatan->isSr() && $photoCount < 5) {
            $warning = "Catatan: Dokumentasi SR baru berisi {$photoCount} foto (disarankan minimal 5 foto). Data tetap tersimpan.";
        }

        return $this->respondSuccess($request, $kegiatan, $message, $warning);
    }

    private function respondSuccess(
        Request $request,
        AbsensiKegiatan $kegiatan,
        string $message,
        ?string $warning = null
    ): JsonResponse|RedirectResponse {
        $redirectUrl = route('petugas.daftar', ['tab' => 'pekerjaan']);

        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);
            if ($warning) {
                $request->session()->flash('warning', $warning);
            }

            return response()->json([
                'ok' => true,
                'id' => $kegiatan->id,
                'message' => $message,
                'warning' => $warning,
                'redirect_url' => $redirectUrl,
            ]);
        }

        $redirect = redirect()->to($redirectUrl)->with('success', $message);
        if ($warning) {
            $redirect->with('warning', $warning);
        }

        return $redirect;
    }
}
