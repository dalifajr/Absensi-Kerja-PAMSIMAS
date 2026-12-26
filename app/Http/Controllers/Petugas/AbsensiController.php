<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Models\AbsensiKegiatan;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\Petugas;
use App\Models\ProjectSetting;
use App\Services\LocationNormalizerService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AbsensiController extends Controller
{
    public function create(Request $request): View
    {
        $setting = ProjectSetting::current();
        $today = now()->toDateString();

        $rawTanggal = (string) $request->query('tanggal', '');
        $workDate = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawTanggal) && $rawTanggal <= $today)
            ? $rawTanggal
            : $today;

        $rawJenis = (string) $request->query('jenis', '');
        $initialJenis = in_array($rawJenis, [AbsensiKegiatan::JENIS_SR, AbsensiKegiatan::JENIS_PIPA], true)
            ? $rawJenis
            : AbsensiKegiatan::JENIS_SR;
        $isNextRelay = $request->boolean('next');

        $petugasList = Petugas::query()
            ->aktif()
            ->orderBy('nama')
            ->get();
        $activePetugasIds = $petugasList->pluck('id')->all();

        // Smart Default Kehadiran Harian: samakan dengan laporan terakhir pada tanggal kerja terpilih (hari ini atau tanggal susulan)
        $latestForWorkDate = AbsensiKegiatan::query()
            ->with('petugas:id')
            ->whereDate('tanggal', $workDate)
            ->orderByDesc('id')
            ->first();

        $smartDefaultFromToday = false;
        $defaultPetugasIds = $activePetugasIds;
        $todaySessionCount = AbsensiKegiatan::query()->whereDate('tanggal', $workDate)->count();
        if ($latestForWorkDate) {
            $dateIds = array_values(array_intersect(
                $latestForWorkDate->petugas->pluck('id')->all(),
                $activePetugasIds
            ));
            if (count($dateIds) > 0) {
                $defaultPetugasIds = $dateIds;
                $smartDefaultFromToday = true;
            }
        }

        // Peta ringkas tim hadir 14 hari terakhir (untuk auto-sync saat petugas memilih tanggal susulan di Langkah 1)
        $recentLogs = AbsensiKegiatan::query()
            ->with('petugas:id')
            ->whereDate('tanggal', '>=', now()->subDays(14)->toDateString())
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get(['id', 'tanggal']);

        $recentDateTeams = [];
        foreach ($recentLogs as $rLog) {
            $dKey = $rLog->tanggal->toDateString();
            if (isset($recentDateTeams[$dKey])) {
                continue;
            }
            $ids = array_values(array_intersect(
                $rLog->petugas->pluck('id')->all(),
                $activePetugasIds
            ));
            if (count($ids) > 0) {
                $recentDateTeams[$dKey] = $ids;
            }
        }

        $todayPetugasNames = $petugasList
            ->whereIn('id', $defaultPetugasIds)
            ->pluck('nama')
            ->values()
            ->all();

        // Daftar sesi pekerjaan yang sedang berjalan (hari ini & sesi lama yang lupa ditutup)
        $activeTodaySessions = AbsensiKegiatan::query()
            ->with(['penerimaBantuan:id,no_urut_pdf,nama', 'petugas:id,nama', 'fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan'])
            ->where('status_sesi', AbsensiKegiatan::SESI_BERJALAN)
            ->whereDate('tanggal', $today)
            ->orderByDesc('id')
            ->get();

        $staleRunningSessions = AbsensiKegiatan::query()
            ->with(['penerimaBantuan:id,no_urut_pdf,nama'])
            ->where('status_sesi', AbsensiKegiatan::SESI_BERJALAN)
            ->whereDate('tanggal', '<', $today)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $workDatePenerimaIds = AbsensiKegiatan::query()
            ->whereDate('tanggal', $workDate)
            ->whereNotNull('penerima_bantuan_id')
            ->pluck('penerima_bantuan_id')
            ->unique()
            ->values()
            ->all();

        $activeTodayByPenerima = $workDate === $today
            ? $activeTodaySessions->whereNotNull('penerima_bantuan_id')->keyBy('penerima_bantuan_id')
            : collect();

        $recentPipaSegments = AbsensiKegiatan::query()
            ->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_PIPA)
            ->whereNotNull('lokasi_titik')
            ->where('lokasi_titik', '!=', '')
            ->orderByDesc('id')
            ->pluck('lokasi_titik')
            ->unique()
            ->take(20)
            ->values()
            ->all();

        $penerimaList = PenerimaBantuan::query()
            ->with([
                'absensiKegiatan:id,penerima_bantuan_id,tahap_pekerjaan,tahapan_pekerjaan',
                'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
            ])
            ->orderByRaw("CASE status WHEN 'progres' THEN 0 WHEN 'belum' THEN 1 ELSE 2 END")
            ->orderBy('no_urut_pdf')
            ->orderBy('nama')
            ->get(['id', 'no_urut_pdf', 'id_cpm', 'nama', 'desa', 'kecamatan', 'lokasi_titik', 'status']);

        $penerimaPayload = $penerimaList->map(function (PenerimaBantuan $p) use ($workDatePenerimaIds, $activeTodayByPenerima) {
            $prog = $p->srProgress();
            $activeSess = $activeTodayByPenerima->get($p->id);
            $existingPhotoCount = (int) $p->absensiKegiatan->sum(fn ($k) => $k->fotoKegiatan->count());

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
                'existing_photo_count' => $existingPhotoCount,
                'has_today_session' => in_array($p->id, $workDatePenerimaIds, true),
                'active_today_session_id' => $activeSess?->id,
                'resume_url' => $activeSess ? route('petugas.absensi.resume', $activeSess) : null,
            ];
        })->values()->all();

        return view('petugas.absensi.create', [
            'setting' => $setting,
            'petugasList' => $petugasList,
            'defaultPetugasIds' => $defaultPetugasIds,
            'smartDefaultFromToday' => $smartDefaultFromToday,
            'workDate' => $workDate,
            'initialJenis' => $initialJenis,
            'isNextRelay' => $isNextRelay,
            'recentDateTeams' => $recentDateTeams,
            'todayPetugasNames' => $todayPetugasNames,
            'todaySessionCount' => $todaySessionCount,
            'activeTodaySessions' => $activeTodaySessions,
            'staleRunningSessions' => $staleRunningSessions,
            'recentPipaSegments' => $recentPipaSegments,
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

        // Normalisasi nama tahap SR lama (mis. dari cache form HP sebelum update) agar tetap valid
        if ($jenisInput === AbsensiKegiatan::JENIS_SR) {
            $mergedInputs = [];
            if ($request->filled('tahap_pekerjaan')) {
                $mergedInputs['tahap_pekerjaan'] = AbsensiKegiatan::normalizeStageName((string) $request->input('tahap_pekerjaan'), 'sr');
            }
            if (is_array($request->input('photo_stages'))) {
                $mergedInputs['photo_stages'] = array_map(
                    fn ($s) => is_string($s) ? (AbsensiKegiatan::normalizeStageName($s, 'sr') ?? $s) : $s,
                    $request->input('photo_stages')
                );
            }
            if (count($mergedInputs) > 0) {
                $request->merge($mergedInputs);
            }
        }

        $validated = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:64'],
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'petugas_ids' => ['required', 'array', 'min:1'],
            'petugas_ids.*' => [
                'integer',
                Rule::exists('petugas', 'id')->where('is_active', true),
            ],
            'jenis_pekerjaan' => ['required', 'in:sr,pipa'],
            'tahap_pekerjaan' => ['nullable', 'string', 'in:' . implode(',', $allowedTahap)],
            'photo_stages' => ['nullable', 'array', 'max:20'],
            'photo_stages.*' => ['nullable', 'string', 'in:' . implode(',', $allowedTahap)],
            'penerima_bantuan_id' => ['required_if:jenis_pekerjaan,sr', 'nullable', 'integer', 'exists:penerima_bantuan,id'],
            'lokasi_titik' => ['nullable', 'string', 'max:255'],
            'lokasi_manual' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'panjang_pipa_meter' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'detail_kegiatan' => ['nullable', 'string', 'max:2000'],
            'status_sesi' => ['nullable', 'in:berjalan,selesai_hari_ini'],
            'continue_next' => ['nullable', 'boolean'],
            'photos' => ['required', 'array', 'min:1', 'max:20'],
            'photos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ], [
            'tanggal.before_or_equal' => 'Tanggal pekerjaan tidak boleh melebihi hari ini.',
            'petugas_ids.required' => 'Pilih minimal satu petugas yang hadir.',
            'petugas_ids.min' => 'Pilih minimal satu petugas yang hadir.',
            'petugas_ids.*.exists' => 'Salah satu petugas yang dipilih sudah nonaktif atau tidak ditemukan.',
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
            throw ValidationException::withMessages([
                'photo_stages' => 'Pilih minimal satu detail/tahap pekerjaan pada foto yang diunggah.',
            ]);
        }

        // Validasi ketat SR: Tahap "Serah Terima" hanya boleh dipilih bila dokumentasi tahap 1-5 sudah lengkap
        if ($validated['jenis_pekerjaan'] === AbsensiKegiatan::JENIS_SR && in_array('Serah Terima', $tahapanUnik, true)) {
            $this->assertSerahTerimaUnlocked((int) $validated['penerima_bantuan_id'], $tahapanUnik);
        }

        // Cegah double-submit akibat sinyal lemot di lapangan
        $existing = AbsensiKegiatan::query()
            ->where('idempotency_key', $validated['idempotency_key'])
            ->first();

        if ($existing) {
            return $this->respondSuccess($request, $existing, 'Absensi ini sudah tersimpan sebelumnya (mencegah duplikasi).');
        }

        $setting = ProjectSetting::current();
        $tanggalNormalized = Carbon::parse($validated['tanggal'])->toDateString();
        $photoFiles = $request->file('photos', []);
        $photoCount = is_array($photoFiles) ? count($photoFiles) : 0;
        $recordedBy = Auth::check()
            ? ('Admin: ' . (Auth::user()?->name ?? 'Admin'))
            : 'Portal Petugas (PIN)';

        $kegiatan = DB::transaction(function () use ($validated, $tanggalNormalized, $request, $setting, $photoFiles, $photoStages, $tahapanUnik, $recordedBy) {
            $lokasiTitik = ! empty($validated['lokasi_titik'])
                ? $this->dedupeLokasi((string) $validated['lokasi_titik'])
                : ($setting->desa_default . ', ' . $setting->kecamatan_default);

            $detailText = trim((string) ($validated['detail_kegiatan'] ?? ''));
            if ($detailText === '') {
                $detailText = implode(', ', $tahapanUnik);
            }

            $isSr = $validated['jenis_pekerjaan'] === AbsensiKegiatan::JENIS_SR;
            $hasSerahTerima = in_array('Serah Terima', $tahapanUnik, true);

            $requestedSesi = $validated['status_sesi'] ?? AbsensiKegiatan::SESI_SELESAI;
            if ($isSr && $hasSerahTerima) {
                $requestedSesi = AbsensiKegiatan::SESI_SELESAI;
            }

            $kegiatan = AbsensiKegiatan::query()->create([
                'idempotency_key' => $validated['idempotency_key'],
                'tanggal' => $tanggalNormalized,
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
                'status_sesi' => $requestedSesi,
                'selesai_at' => $requestedSesi === AbsensiKegiatan::SESI_SELESAI ? now() : null,
                'recorded_by' => $recordedBy,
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
            $this->storePhotos($kegiatan, $photoFiles, $photoStages, $tahapanUnik[0]);

            // Sinkronkan status penerima manfaat secara otomatis (Progres vs Selesai jika Serah Terima)
            if ($kegiatan->isSr() && $kegiatan->penerima_bantuan_id) {
                $penerima = PenerimaBantuan::query()->find($kegiatan->penerima_bantuan_id);
                if ($penerima) {
                    // Hanya perbarui lokasi_titik master penerima dari patokan manual (cegah alamat GPS luar desa menimpa data penerima)
                    $manualLokasi = $request->has('lokasi_manual')
                        ? trim((string) ($validated['lokasi_manual'] ?? ''))
                        : trim((string) ($validated['lokasi_titik'] ?? ''));

                    if ($manualLokasi !== '') {
                        $penerima->update(['lokasi_titik' => $this->dedupeLokasi($manualLokasi)]);
                    }
                    $penerima->syncStatusFromHistory();
                }
            }

            return $kegiatan;
        });

        $petugasRecorded = count(array_unique($validated['petugas_ids']));
        $tanggalLabel = $kegiatan->tanggal->translatedFormat('d M Y');
        $sesiNote = $kegiatan->isBerjalan()
            ? ' Sesi ditandai Sedang Berjalan agar mudah dilanjutkan nanti.'
            : '';
        $message = "Absensi tanggal {$tanggalLabel} ({$petugasRecorded} petugas hadir) dan dokumentasi {$kegiatan->jenisLabel()} berhasil disimpan.{$sesiNote}";
        $warning = null;

        if ($kegiatan->isSr() && $kegiatan->penerima_bantuan_id) {
            $penerimaAfter = PenerimaBantuan::query()->find($kegiatan->penerima_bantuan_id);
            $totalBeneficiaryPhotos = FotoKegiatan::query()
                ->whereHas('kegiatan', fn ($q) => $q->where('penerima_bantuan_id', $kegiatan->penerima_bantuan_id))
                ->count();
            $isSrComplete = $penerimaAfter && $penerimaAfter->status === PenerimaBantuan::STATUS_SELESAI;

            if (! $isSrComplete && $totalBeneficiaryPhotos < 5) {
                $warning = "Catatan: Dokumentasi SR baru berisi {$totalBeneficiaryPhotos} foto (disarankan minimal 5 foto). Data tetap tersimpan.";
            }
        }

        return $this->respondSuccess($request, $kegiatan, $message, $warning, $request->boolean('continue_next'));
    }

    /**
     * Halaman Resume Pekerjaan: lanjutkan unggah foto tahap berikutnya pada sesi yang sama tanpa absen ulang.
     */
    public function resume(AbsensiKegiatan $absensi): View
    {
        $absensi->load([
            'penerimaBantuan.absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
            'petugas:id,nama,jabatan,is_active',
            'fotoKegiatan',
        ]);

        $setting = ProjectSetting::current();
        $petugasList = Petugas::query()
            ->aktif()
            ->orderBy('nama')
            ->get();

        // Pastikan petugas lama yang sudah tercatat tetap tampil meski kemudian dinonaktifkan
        $attachedIds = $absensi->petugas->pluck('id')->all();
        $missingAttached = $absensi->petugas->filter(fn (Petugas $p) => ! $petugasList->contains('id', $p->id));
        $allSelectablePetugas = $petugasList->concat($missingAttached)->values();

        $stageOptions = AbsensiKegiatan::tahapOptions($absensi->jenis_pekerjaan);
        $completedStages = $absensi->isSr() && $absensi->penerimaBantuan
            ? $absensi->penerimaBantuan->completedSrTahap()
            : $absensi->allTahap();

        return view('petugas.absensi.resume', [
            'setting' => $setting,
            'absensi' => $absensi,
            'petugasList' => $allSelectablePetugas,
            'attachedPetugasIds' => $attachedIds,
            'stageOptions' => $stageOptions,
            'completedStages' => $completedStages,
            'resumeToken' => (string) Str::uuid(),
        ]);
    }

    /**
     * Simpan lanjutan foto / update meter pipa / petugas susulan pada sesi pekerjaan yang sama.
     */
    public function appendProgress(Request $request, AbsensiKegiatan $absensi): JsonResponse|RedirectResponse
    {
        $allowedTahap = AbsensiKegiatan::tahapOptions($absensi->jenis_pekerjaan);

        if ($absensi->isSr() && is_array($request->input('photo_stages'))) {
            $request->merge([
                'photo_stages' => array_map(
                    fn ($s) => is_string($s) ? (AbsensiKegiatan::normalizeStageName($s, 'sr') ?? $s) : $s,
                    $request->input('photo_stages')
                ),
            ]);
        }

        $validated = $request->validate([
            'resume_token' => ['nullable', 'string', 'max:64'],
            'petugas_ids' => ['nullable', 'array', 'min:1'],
            'petugas_ids.*' => ['integer', 'exists:petugas,id'],
            'lokasi_titik' => ['nullable', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'panjang_pipa_meter' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'catatan_tambahan' => ['nullable', 'string', 'max:1500'],
            'status_sesi' => ['nullable', 'in:berjalan,selesai_hari_ini'],
            'photos' => ['nullable', 'array', 'max:20'],
            'photos.*' => ['image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
            'photo_stages' => ['nullable', 'array', 'max:20'],
            'photo_stages.*' => ['nullable', 'string', 'in:' . implode(',', $allowedTahap)],
        ], [
            'photo_stages.*.in' => 'Salah satu tahap pekerjaan pada foto tidak valid.',
            'photos.*.image' => 'Setiap file dokumentasi harus berupa gambar.',
            'photos.*.max' => 'Ukuran maksimal per foto adalah 8 MB.',
        ]);

        // Idempotensi anti-foto-ganda saat retry sinyal lemah di halaman Resume
        $resumeToken = trim((string) ($validated['resume_token'] ?? ''));
        if ($resumeToken !== '' && ! Cache::add('resume_idem:' . $resumeToken, true, 600)) {
            return $this->respondSuccess($request, $absensi, 'Lanjutan pekerjaan ini sudah tersimpan sebelumnya (mencegah duplikasi foto).');
        }

        $photoFiles = $request->file('photos', []);
        $photoCount = is_array($photoFiles) ? count($photoFiles) : 0;
        $photoStages = is_array($validated['photo_stages'] ?? null) ? array_values($validated['photo_stages']) : [];
        $newStages = array_values(array_filter(
            $allowedTahap,
            fn (string $s) => in_array($s, $photoStages, true)
        ));

        $targetSesi = $validated['status_sesi'] ?? $absensi->status_sesi ?? AbsensiKegiatan::SESI_BERJALAN;

        // Cek apakah daftar petugas atau lokasi berubah agar koreksi pekerja susulan tanpa foto baru tetap bisa disimpan
        $existingPetugasIds = $absensi->petugas()->pluck('petugas.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $incomingPetugasIds = ! empty($validated['petugas_ids'])
            ? collect($validated['petugas_ids'])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all()
            : $existingPetugasIds;
        $petugasChanged = $incomingPetugasIds !== $existingPetugasIds;
        $lokasiChanged = $request->filled('lokasi_titik')
            && $this->dedupeLokasi((string) $validated['lokasi_titik']) !== (string) $absensi->lokasi_titik;

        if (
            $photoCount === 0
            && $targetSesi !== AbsensiKegiatan::SESI_SELESAI
            && ! $request->filled('panjang_pipa_meter')
            && ! $request->filled('catatan_tambahan')
            && ! $petugasChanged
            && ! $lokasiChanged
        ) {
            if ($resumeToken !== '') {
                Cache::forget('resume_idem:' . $resumeToken);
            }
            throw ValidationException::withMessages([
                'photos' => 'Unggah minimal 1 foto lanjutan, ubah data petugas/meter/catatan, atau klik "Simpan & Selesai Hari Ini".',
            ]);
        }

        if ($photoCount > 0 && count($newStages) === 0) {
            if ($resumeToken !== '') {
                Cache::forget('resume_idem:' . $resumeToken);
            }
            throw ValidationException::withMessages([
                'photo_stages' => 'Pilih tahap pekerjaan untuk foto lanjutan yang diunggah.',
            ]);
        }

        if ($absensi->isSr() && $absensi->penerima_bantuan_id && in_array('Serah Terima', $newStages, true)) {
            try {
                $this->assertSerahTerimaUnlocked((int) $absensi->penerima_bantuan_id, $newStages);
            } catch (ValidationException $e) {
                if ($resumeToken !== '') {
                    Cache::forget('resume_idem:' . $resumeToken);
                }
                throw $e;
            }
        }

        $setting = ProjectSetting::current();

        DB::transaction(function () use ($absensi, $validated, $request, $setting, $photoFiles, $photoStages, $newStages, $targetSesi) {
            if ($photoCount = (is_array($photoFiles) ? count($photoFiles) : 0)) {
                $this->storePhotos($absensi, $photoFiles, $photoStages, $newStages[0] ?? $allowedTahap[0] ?? 'Dokumentasi');
            }

            $updates = [];
            if ($request->filled('lokasi_titik')) {
                $updates['lokasi_titik'] = $this->dedupeLokasi((string) $validated['lokasi_titik']);
            }
            if (! $absensi->latitude && $request->filled('latitude')) {
                $updates['latitude'] = $validated['latitude'];
            }
            if (! $absensi->longitude && $request->filled('longitude')) {
                $updates['longitude'] = $validated['longitude'];
            }
            if ($absensi->isPipa() && $request->filled('panjang_pipa_meter')) {
                // Overwrite nilai meter pada sesi yang sama -> mencegah hitung ganda meter pipa!
                $updates['panjang_pipa_meter'] = $validated['panjang_pipa_meter'];
            }
            if ($request->filled('catatan_tambahan')) {
                $extra = trim((string) $validated['catatan_tambahan']);
                $currentDetail = trim((string) $absensi->detail_kegiatan);
                $updates['detail_kegiatan'] = $currentDetail !== ''
                    ? ($currentDetail . ' | ' . $extra)
                    : $extra;
            }

            // Jika SR baru mencapai Serah Terima, otomatis tandai sesi selesai hari ini
            $finalSesi = ($absensi->isSr() && in_array('Serah Terima', $newStages, true))
                ? AbsensiKegiatan::SESI_SELESAI
                : $targetSesi;
            $updates['status_sesi'] = $finalSesi;
            $updates['selesai_at'] = $finalSesi === AbsensiKegiatan::SESI_SELESAI
                ? ($absensi->selesai_at ?? now())
                : null;

            if (count($updates) > 0) {
                $absensi->update($updates);
            }

            // Sinkron petugas hadir (pertahankan snapshot tarif pekerja lama, buat snapshot baru bagi pekerja tambahan)
            if (! empty($validated['petugas_ids'])) {
                $this->syncPetugasPreservingSnapshots($absensi, array_unique($validated['petugas_ids']), $setting);
            }

            $absensi->syncTahapanFromPhotos();

            if ($absensi->isSr() && $absensi->penerima_bantuan_id) {
                $penerima = PenerimaBantuan::query()->find($absensi->penerima_bantuan_id);
                $penerima?->syncStatusFromHistory();
            }
        });

        $absensi->refresh();
        if ($absensi->isSelesaiHariIni()) {
            $statusMsg = 'Pekerjaan berhasil diperbarui dan ditandai Selesai untuk Hari Ini.';
        } elseif ($photoCount > 0) {
            $statusMsg = "Berhasil menambahkan {$photoCount} foto lanjutan. Sesi tetap Berjalan agar mudah dilanjutkan nanti.";
        } else {
            $statusMsg = 'Data sesi pekerjaan (petugas/lokasi/catatan) berhasil diperbarui. Sesi tetap Berjalan.';
        }

        return $this->respondSuccess($request, $absensi, $statusMsg);
    }

    /**
     * Hapus foto salah oleh Petugas KHUSUS pada sesi yang masih berjalan hari ini (minimal tetap tersisa 1 foto).
     */
    public function destroyActivePhoto(AbsensiKegiatan $absensi, FotoKegiatan $foto): RedirectResponse
    {
        abort_unless((int) $foto->absensi_kegiatan_id === (int) $absensi->id, 404);

        if (! $absensi->isBerjalan() || ! $absensi->isToday()) {
            return back()->withErrors([
                'foto' => 'Penghapusan foto oleh petugas hanya diizinkan pada sesi yang sedang berjalan hari ini. Hubungi Admin untuk moderasi sesi lama/sudah ditutup.',
            ]);
        }

        if ($absensi->fotoKegiatan()->count() <= 1) {
            return back()->withErrors([
                'foto' => 'Minimal harus tersisa 1 foto dokumentasi pada sesi ini. Unggah foto pengganti terlebih dahulu sebelum menghapus foto ini.',
            ]);
        }

        Storage::disk('local')->delete($foto->file_path);
        Storage::disk('public')->delete($foto->file_path);
        $foto->delete();

        $absensi->syncTahapanFromPhotos();

        if ($absensi->isSr() && $absensi->penerima_bantuan_id) {
            $penerima = PenerimaBantuan::query()->find($absensi->penerima_bantuan_id);
            $penerima?->syncStatusFromHistory();
        }

        return back()->with('success', 'Foto berhasil dihapus dan daftar tahapan sesi telah diperbarui.');
    }

    /**
     * Tandai sesi pekerjaan selesai untuk hari ini (1-klik tanpa perlu upload foto tambahan).
     */
    public function markDoneToday(AbsensiKegiatan $absensi): RedirectResponse
    {
        $absensi->update([
            'status_sesi' => AbsensiKegiatan::SESI_SELESAI,
            'selesai_at' => now(),
        ]);

        $targetName = $absensi->penerimaBantuan?->nama ?? $absensi->lokasi_titik ?? $absensi->jenisLabel();

        return back()->with('success', "Sesi pekerjaan \"{$targetName}\" ditandai Selesai untuk Hari Ini.");
    }

    /**
     * Buka kembali sesi pekerjaan hari ini agar dapat ditambah foto lanjutan.
     */
    public function reopenToday(AbsensiKegiatan $absensi): RedirectResponse
    {
        if (! $absensi->isToday()) {
            return back()->withErrors([
                'sesi' => 'Hanya sesi pekerjaan hari ini yang dapat dibuka kembali oleh petugas. Untuk koreksi tanggal sebelumnya, gunakan menu Moderasi Admin.',
            ]);
        }

        $absensi->update([
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
            'selesai_at' => null,
        ]);

        return redirect()
            ->route('petugas.absensi.resume', $absensi)
            ->with('success', 'Sesi pekerjaan dibuka kembali. Anda dapat menambahkan foto lanjutan.');
    }

    /**
     * @param  array<int, string>  $incomingStages
     */
    private function assertSerahTerimaUnlocked(int $penerimaId, array $incomingStages): void
    {
        $penerimaCheck = PenerimaBantuan::query()
            ->with([
                'absensiKegiatan:id,penerima_bantuan_id,tahap_pekerjaan,tahapan_pekerjaan',
                'absensiKegiatan.fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan',
            ])
            ->find($penerimaId);

        $existingStages = $penerimaCheck ? $penerimaCheck->completedSrTahap() : [];
        $prereqStages = AbsensiKegiatan::srPrereqStages();
        $combinedStages = array_unique(array_merge($existingStages, $incomingStages));
        $missingPrereq = array_values(array_diff($prereqStages, $combinedStages));

        if (count($missingPrereq) > 0) {
            throw ValidationException::withMessages([
                'photo_stages' => 'Tahap Serah Terima belum dapat dipilih karena dokumentasi tahap 1-4 belum lengkap. Kurang: ' . implode(', ', $missingPrereq) . '.',
            ]);
        }
    }

    /**
     * @param  mixed  $photoFiles
     * @param  array<int, mixed>  $photoStages
     */
    private function storePhotos(AbsensiKegiatan $kegiatan, mixed $photoFiles, array $photoStages, string $fallbackStage): void
    {
        if (! is_array($photoFiles)) {
            return;
        }

        $folder = 'kegiatan/' . now()->format('Y/m');
        foreach (array_values($photoFiles) as $idx => $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }
            $path = $file->store($folder, 'local');
            $stageForPhoto = (isset($photoStages[$idx]) && is_string($photoStages[$idx]) && $photoStages[$idx] !== '')
                ? $photoStages[$idx]
                : $fallbackStage;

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

    /**
     * @param  array<int, int|string>  $petugasIds
     */
    private function syncPetugasPreservingSnapshots(AbsensiKegiatan $kegiatan, array $petugasIds, ProjectSetting $setting): void
    {
        $existingPivots = $kegiatan->absensiPetugas()
            ->get()
            ->keyBy('petugas_id');

        $petugasModels = Petugas::query()
            ->whereIn('id', $petugasIds)
            ->get();

        $syncData = [];
        foreach ($petugasModels as $petugas) {
            $old = $existingPivots->get($petugas->id);
            $syncData[$petugas->id] = [
                'upah_hok_snapshot' => $old ? (int) $old->upah_hok_snapshot : $petugas->effectiveUpahHok($setting),
                'pakai_tarif_default' => $old ? (bool) $old->pakai_tarif_default : $petugas->usesDefaultTarif(),
            ];
        }

        $kegiatan->petugas()->sync($syncData);
    }

    private function dedupeLokasi(string $raw): string
    {
        return app(LocationNormalizerService::class)->normalizeAddress($raw);
    }

    private function respondSuccess(
        Request $request,
        AbsensiKegiatan $kegiatan,
        string $message,
        ?string $warning = null,
        bool $continueNext = false
    ): JsonResponse|RedirectResponse {
        if ($continueNext) {
            $nextParams = ['next' => 1];
            $kegDate = $kegiatan->tanggal ? $kegiatan->tanggal->toDateString() : now()->toDateString();
            if ($kegDate !== now()->toDateString()) {
                $nextParams['tanggal'] = $kegDate;
            }
            if ($kegiatan->isPipa()) {
                $nextParams['jenis'] = AbsensiKegiatan::JENIS_PIPA;
            }
            $redirectUrl = route('petugas.absensi.create', $nextParams);
        } else {
            $redirectUrl = route('petugas.daftar', ['tab' => 'pekerjaan']);
        }

        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);
            if ($warning) {
                $request->session()->flash('warning', $warning);
            }

            return response()->json([
                'ok' => true,
                'id' => $kegiatan->id,
                'status_sesi' => $kegiatan->status_sesi,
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
