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
            ->with([
                'absensiKegiatan:id,penerima_bantuan_id,tahap_pekerjaan,tahapan_pekerjaan',
                'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
            ])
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
            'tahap_pekerjaan' => ['nullable', 'string', 'in:' . implode(',', $allowedTahap)],
            'photo_stages' => ['nullable', 'array', 'max:20'],
            'photo_stages.*' => ['nullable', 'string', 'in:' . implode(',', $allowedTahap)],
            'penerima_bantuan_id' => ['required_if:jenis_pekerjaan,sr', 'nullable', 'integer', 'exists:penerima_bantuan,id'],
            'lokasi_titik' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'panjang_pipa_meter' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'detail_kegiatan' => ['nullable', 'string', 'max:2000'],
            'photos' => ['required', 'array', 'min:1', 'max:20'],
            'photos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ], [
            'petugas_ids.required' => 'Pilih minimal satu petugas yang hadir.',
            'petugas_ids.min' => 'Pilih minimal satu petugas yang hadir.',
            'tahap_pekerjaan.in' => 'Pilihan detail pekerjaan tidak sesuai dengan jenis pekerjaan.',
            'photo_stages.*.in' => 'Salah satu tahap pekerjaan pada foto tidak valid.',
            'penerima_bantuan_id.required_if' => 'Pilih nama penerima manfaat untuk pekerjaan Pemasangan SR.',
            'photos.required' => 'Unggah minimal 1 foto dokumentasi pekerjaan terlebih dahulu.',
            'photos.min' => 'Unggah minimal 1 foto dokumentasi pekerjaan terlebih dahulu.',
            'photos.*.image' => 'Setiap file dokumentasi harus berupa gambar.',
            'photos.*.max' => 'Ukuran maksimal per foto adalah 8 MB.',
        ]);

        // Susun daftar seluruh tahap unik yang dikerjakan dalam 1x submit ini
        $photoStages = is_array($validated['photo_stages'] ?? null) ? array_values($validated['photo_stages']) : [];
        $collectedStages = array_values(array_filter($photoStages, fn ($s) => is_string($s) && $s !== ''));
        if (! empty($validated['tahap_pekerjaan']) && count($collectedStages) === 0) {
            $collectedStages[] = $validated['tahap_pekerjaan'];
        }
        $tahapanUnik = array_values(array_filter(
            $allowedTahap,
            fn (string $stage) => in_array($stage, $collectedStages, true)
        ));

        if (count($tahapanUnik) === 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'photo_stages' => 'Pilih minimal satu detail/tahap pekerjaan pada foto yang diunggah.',
            ]);
        }

        // Validasi ketat SR: Tahap "Serah Terima" hanya boleh dipilih bila dokumentasi tahap 1-5 sudah lengkap
        if ($validated['jenis_pekerjaan'] === AbsensiKegiatan::JENIS_SR && in_array('Serah Terima', $tahapanUnik, true)) {
            $penerimaCheck = PenerimaBantuan::query()
                ->with([
                    'absensiKegiatan:id,penerima_bantuan_id,tahap_pekerjaan,tahapan_pekerjaan',
                    'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
                ])
                ->find($validated['penerima_bantuan_id']);

            $existingStages = $penerimaCheck ? $penerimaCheck->completedSrTahap() : [];
            $prereqStages = array_slice(AbsensiKegiatan::TAHAP_SR, 0, 5);
            $combinedStages = array_unique(array_merge($existingStages, $tahapanUnik));
            $missingPrereq = array_values(array_diff($prereqStages, $combinedStages));

            if (count($missingPrereq) > 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'photo_stages' => 'Tahap Serah Terima belum dapat dipilih karena dokumentasi tahap 1-5 belum lengkap. Kurang: ' . implode(', ', $missingPrereq) . '.',
                ]);
            }
        }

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

        $kegiatan = DB::transaction(function () use ($validated, $setting, $photoFiles, $photoStages, $tahapanUnik) {
            $lokasiTitik = ! empty($validated['lokasi_titik'])
                ? trim($validated['lokasi_titik'])
                : ($setting->desa_default . ', ' . $setting->kecamatan_default);

            $detailText = trim((string) ($validated['detail_kegiatan'] ?? ''));
            if ($detailText === '') {
                $detailText = implode(', ', $tahapanUnik);
            }

            $isSr = $validated['jenis_pekerjaan'] === AbsensiKegiatan::JENIS_SR;
            $hasSerahTerima = in_array('Serah Terima', $tahapanUnik, true);

            $kegiatan = AbsensiKegiatan::query()->create([
                'idempotency_key' => $validated['idempotency_key'],
                'tanggal' => $validated['tanggal'],
                'jenis_pekerjaan' => $validated['jenis_pekerjaan'],
                'tahap_pekerjaan' => $tahapanUnik[0],
                'tahapan_pekerjaan' => $tahapanUnik,
                'penerima_bantuan_id' => $isSr ? $validated['penerima_bantuan_id'] : null,
                'lokasi_titik' => $lokasiTitik,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'panjang_pipa_meter' => ! $isSr ? ($validated['panjang_pipa_meter'] ?? null) : null,
                'detail_kegiatan' => $detailText,
                'status_sr_hasil' => $isSr ? ($hasSerahTerima ? PenerimaBantuan::STATUS_SELESAI : PenerimaBantuan::STATUS_PROGRES) : null,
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

            // Simpan foto dokumentasi beserta label tahap pekerjaan masing-masing foto
            if (is_array($photoFiles)) {
                $folder = 'kegiatan/' . now()->format('Y/m');
                foreach (array_values($photoFiles) as $idx => $file) {
                    if (! $file || ! $file->isValid()) {
                        continue;
                    }
                    $path = $file->store($folder, 'local');
                    $stageForPhoto = $photoStages[$idx] ?? $tahapanUnik[0];
                    FotoKegiatan::query()->create([
                        'absensi_kegiatan_id' => $kegiatan->id,
                        'tahap_pekerjaan' => $stageForPhoto,
                        'file_path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'ukuran_kb' => (int) ceil(($file->getSize() ?: 0) / 1024),
                        'has_watermark' => true,
                    ]);
                }
            }

            // Sinkronkan status penerima manfaat secara otomatis (Progres vs Selesai jika Serah Terima)
            if ($kegiatan->isSr() && $kegiatan->penerima_bantuan_id) {
                $penerima = PenerimaBantuan::query()->find($kegiatan->penerima_bantuan_id);
                if ($penerima) {
                    if (! empty($validated['lokasi_titik'])) {
                        $penerima->update(['lokasi_titik' => trim($validated['lokasi_titik'])]);
                    }
                    $penerima->syncStatusFromHistory();
                }
            }

            return $kegiatan;
        });

        $petugasRecorded = count(array_unique($validated['petugas_ids']));
        $message = "Absensi ({$petugasRecorded} petugas hadir) dan dokumentasi {$kegiatan->jenisLabel()} berhasil disimpan.";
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
