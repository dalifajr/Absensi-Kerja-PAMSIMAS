@php
    $showBottomNav = false;
@endphp
@extends('layouts.app')

@section('title', 'Lanjutkan Pekerjaan - HAMP 2026')

@section('content')
<div class="stack" style="padding-bottom: 108px;">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; flex-wrap:wrap;">
        <div>
            <h1 class="page-title" style="margin:0;">Lanjutkan Pekerjaan</h1>
            <p class="page-subtitle">Tambahkan foto tahap berikutnya pada sesi yang sama tanpa absen ulang.</p>
        </div>
        <a href="{{ route('petugas.daftar', ['tab' => 'pekerjaan']) }}" class="btn btn-outlined btn-sm">&larr; Kembali</a>
    </div>

    {{-- Error Banner Async --}}
    <div id="resumeErrorBanner" class="alert alert-error" style="display:none;" role="alert"></div>

    {{-- Peringatan Keras Jika Sesi Berasal dari Hari Sebelumnya (Proteksi HOK Hari Ini) --}}
    @if(! $absensi->isToday())
        <div class="alert alert-warning" style="font-size:13px;">
            <div style="font-weight:800; margin-bottom:4px;">Perhatian: Ini Sesi Tanggal {{ $absensi->tanggal->translatedFormat('d M Y') }} (Bukan Hari Ini)</div>
            <p style="margin:0 0 10px;">
                Menambahkan foto di halaman ini akan tercatat ke tanggal <strong>{{ $absensi->tanggal->translatedFormat('d M Y') }}</strong> dan <strong>tidak menambah HOK untuk hari ini</strong>.
                Jika Anda sedang mengerjakan lanjutan hari ini, tutup sesi lama ini lalu mulai sesi baru hari ini.
            </p>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                @if($absensi->isBerjalan())
                    <form method="POST" action="{{ route('petugas.absensi.selesai', $absensi) }}" style="margin:0;">
                        @csrf
                        <button type="submit" class="btn btn-success btn-sm">Tutup Sesi Kemarin</button>
                    </form>
                @endif
                <a href="{{ route('petugas.absensi.create', $absensi->penerima_bantuan_id ? ['penerima_id' => $absensi->penerima_bantuan_id] : []) }}" class="btn btn-primary btn-sm">Buat Sesi Baru Hari Ini</a>
            </div>
        </div>
    @endif

    {{-- Kartu Info Sesi Aktif --}}
    <section class="card" style="border-color:var(--primary);">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; flex-wrap:wrap;">
            <div>
                <div style="display:flex; flex-wrap:wrap; gap:6px; margin-bottom:6px;">
                    <span class="badge {{ $absensi->isSr() ? 'badge-primary' : 'badge-neutral' }}">{{ $absensi->jenisLabel() }}</span>
                    <span class="badge {{ $absensi->isBerjalan() ? 'badge-progres' : 'badge-selesai' }}">{{ $absensi->sesiLabel() }}</span>
                </div>
                <h2 style="margin:0; font-size:17px;">
                    @if($absensi->penerimaBantuan)
                        {{ $absensi->penerimaBantuan->no_urut_pdf ? '#' . $absensi->penerimaBantuan->no_urut_pdf . ' ' : '' }}{{ $absensi->penerimaBantuan->nama }}
                    @else
                        {{ $absensi->lokasi_titik ?: 'Pemasangan Jalur Pipa' }}
                    @endif
                </h2>
                <div class="muted" style="font-size:13px; margin-top:2px;">
                    Tanggal: <strong>{{ $absensi->tanggal->translatedFormat('d M Y') }}</strong>
                    @if($absensi->isPipa() && $absensi->panjang_pipa_meter)
                        &middot; Panjang tercatat: <strong>{{ number_format((float) $absensi->panjang_pipa_meter, 1, ',', '.') }} m</strong>
                    @endif
                </div>
            </div>
            @if($absensi->isBerjalan())
                <form method="POST" action="{{ route('petugas.absensi.selesai', $absensi) }}" onsubmit="return confirm('Tandai sesi pekerjaan ini Selesai untuk Hari Ini?')" style="margin:0;">
                    @csrf
                    <button type="submit" class="btn btn-success btn-sm">Tandai Selesai Hari Ini</button>
                </form>
            @endif
        </div>
    </section>

    {{-- Checklist Kelengkapan Tahapan Live --}}
    <section class="card" id="stageChecklistCard">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
            <h2 class="section-title" style="margin:0;">Kelengkapan Tahapan</h2>
            <span id="stageChecklistBadge" class="badge badge-primary">0%</span>
        </div>
        <div id="stageProgressTrack" class="progress-track" style="margin-bottom:10px; {{ $absensi->isSr() ? '' : 'display:none;' }}">
            <div id="stageProgressFill" class="progress-fill" style="width:0%;"></div>
        </div>
        <div id="stageChecklistGrid" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:6px;"></div>
        <div id="serahTerimaLockNote" style="display:none; margin-top:10px; font-size:12px; font-weight:600; padding:8px 10px; border-radius:8px;"></div>
        <div id="allStagesDoneHint" class="alert alert-success" style="display:none; margin:10px 0 0; font-size:12px;">
            Seluruh tahapan dokumentasi sudah lengkap! Disarankan menekan tombol hijau <strong>Simpan &amp; Selesai Hari Ini</strong>.
        </div>
    </section>

    {{-- Foto yang Sudah Diunggah pada Sesi Ini --}}
    @php
        $canDeleteTodayPhoto = $absensi->isBerjalan() && $absensi->isToday() && $absensi->fotoKegiatan->count() > 1;
    @endphp
    <section class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
            <h2 class="section-title" style="margin:0;">Foto Tersimpan di Sesi Ini ({{ $absensi->fotoKegiatan->count() }})</h2>
            @if($canDeleteTodayPhoto)
                <span class="muted" style="font-size:11px;">Ketuk &times; jika ada foto salah/buram</span>
            @endif
        </div>
        @if($absensi->fotoKegiatan->isEmpty())
            <div class="muted" style="font-size:13px;">Belum ada foto tersimpan.</div>
        @else
            <div class="photo-grid">
                @foreach($absensi->fotoKegiatan as $foto)
                    @php
                        $capStage = $foto->tahap_pekerjaan ?: $absensi->tahap_pekerjaan;
                        $capText = ($absensi->penerimaBantuan?->nama ?? $absensi->jenisLabel()) . ($capStage ? ' - ' . $capStage : '');
                    @endphp
                    <div class="photo-thumb-card">
                        <img src="{{ $foto->url() }}" alt="Foto tersimpan" loading="lazy" style="cursor:pointer;" data-lightbox-src="{{ $foto->url() }}" data-lightbox-caption="{{ $capText }}">
                        @if($capStage)
                            <span style="position:absolute; left:6px; bottom:6px; right:6px; background:rgba(15,23,42,0.82); color:#fff; font-size:11px; font-weight:700; padding:3px 6px; border-radius:6px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $capStage }}</span>
                        @endif
                        @if($canDeleteTodayPhoto)
                            <form method="POST" action="{{ route('petugas.absensi.foto.destroy', [$absensi, $foto]) }}" onsubmit="return confirm('Hapus foto ini dari sesi berjalan hari ini?')" style="margin:0;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="photo-remove-btn" title="Hapus foto salah">&times;</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <form id="resumeForm" method="POST" action="{{ route('petugas.absensi.append', $absensi) }}" enctype="multipart/form-data" class="stack">
        @csrf
        <input type="hidden" name="resume_token" id="resumeTokenInput" value="{{ $resumeToken }}">
        <input type="hidden" name="latitude" id="latInput" value="{{ $absensi->latitude }}">
        <input type="hidden" name="longitude" id="lngInput" value="{{ $absensi->longitude }}">
        <input type="hidden" name="status_sesi" id="statusSesiInput" value="berjalan">

        {{-- Update Lokasi & Panjang Pipa (Khusus Jalur Pipa, Memperbarui Sesi Ini Tanpa Hitung Ganda) --}}
        @if($absensi->isPipa())
            <section class="card">
                <h2 class="section-title">Perbarui Lokasi &amp; Panjang Pipa Sesi Ini</h2>
                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="lokasiInput">Lokasi / Segmen Jalur Pipa</label>
                        <input id="lokasiInput" type="text" name="lokasi_titik" class="form-control" value="{{ old('lokasi_titik', $absensi->lokasi_titik) }}">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="panjangPipaInput">Total Panjang Pipa Sesi Ini (Meter)</label>
                        <input id="panjangPipaInput" type="number" name="panjang_pipa_meter" inputmode="decimal" step="any" min="0" class="form-control" value="{{ old('panjang_pipa_meter', $absensi->panjang_pipa_meter) }}" placeholder="Contoh: 120">
                        <div class="form-help">Mengisi angka di sini memperbarui meter sesi ini (tidak akan terhitung ganda).</div>
                    </div>
                </div>
            </section>
        @else
            <input type="hidden" id="lokasiInput" name="lokasi_titik" value="{{ $absensi->lokasi_titik }}">
        @endif

        {{-- Unggah Foto Lanjutan --}}
        <section class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
                <h2 class="section-title" style="margin:0;">Tambah Foto Tahap Berikutnya</h2>
                <span id="photoCountBadge" class="badge badge-neutral">0 foto baru</span>
            </div>

            <div class="card-tonal" style="margin-bottom:12px;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                    <div style="font-size:13px;" id="gpsStatusText">Mencari lokasi GPS perangkat untuk watermark...</div>
                    <div style="display:flex; gap:6px; flex-wrap:wrap;">
                        <button type="button" id="retryGpsBtn" class="btn btn-outlined btn-sm" style="min-height:36px; font-size:12px;">Perbarui GPS</button>
                        <button type="button" id="rewatermarkAllBtn" class="btn btn-tonal btn-sm" style="min-height:36px; font-size:12px; display:none;">Perbarui Watermark</button>
                    </div>
                </div>
                <label style="display:flex; align-items:center; gap:8px; margin-top:8px; padding-top:8px; border-top:1px solid var(--outline-variant); font-size:12px; cursor:pointer;">
                    <input type="checkbox" id="useGpsWatermarkCb" checked style="width:18px; height:18px; accent-color:var(--primary);">
                    <span>Sertakan alamat &amp; koordinat GPS perangkat di watermark</span>
                </label>
                <div id="gpsOutsideWarning" class="alert alert-warning" style="display:none; margin:8px 0 0; font-size:12px; padding:8px 10px;">
                    Lokasi GPS perangkat terdeteksi di luar <strong>Desa {{ $setting->desa_default }} / Kec. {{ $setting->kecamatan_default }}</strong>. Lepas centang GPS di atas bila mengunggah galeri dari luar lokasi proyek.
                </div>
            </div>

            <div id="watermarkPreviewInfo" class="card-tonal" style="margin-bottom:10px; font-size:13px;"></div>

            <div class="grid-2" style="margin-bottom:12px;">
                <button type="button" id="cameraBtn" class="btn btn-primary btn-full">Ambil dari Kamera</button>
                <button type="button" id="galleryBtn" class="btn btn-tonal btn-full">Pilih dari Galeri</button>
            </div>

            <input type="file" id="cameraInput" accept="image/*" capture="environment" style="display:none;">
            <input type="file" id="galleryInput" accept="image/*" multiple style="display:none;">

            <div id="photoQueueStatus" class="alert alert-info" style="display:none;"></div>
            <div id="photoPreviewGrid" class="photo-grid"></div>
        </section>

        {{-- Petugas Hadir (Bisa dibuka bila ada pekerja menyusul) --}}
        <details class="card" style="padding:14px;">
            <summary style="cursor:pointer; font-weight:700; font-size:14px;">
                Petugas Hadir ({{ $absensi->petugas->count() }} orang) &mdash; <span class="muted" style="font-weight:500;">Ketuk jika ada pekerja menyusul / koreksi</span>
            </summary>
            <div class="grid-2" style="margin-top:12px;">
                @foreach($petugasList as $p)
                    @php
                        $isChecked = in_array($p->id, $attachedPetugasIds, true);
                    @endphp
                    <label class="check-card petugas-card {{ $isChecked ? 'is-selected' : '' }}">
                        <input type="checkbox" name="petugas_ids[]" value="{{ $p->id }}" class="petugas-checkbox" {{ $isChecked ? 'checked' : '' }}>
                        <div style="min-width:0;">
                            <div style="font-weight:700; font-size:14px;">{{ $p->nama }}</div>
                            <div class="muted" style="font-size:12px;">{{ $p->jabatan ?: 'Petugas Lapangan' }}</div>
                        </div>
                    </label>
                @endforeach
            </div>
        </details>

        {{-- Catatan Tambahan --}}
        <section class="card">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label" for="catatanTambahan">Catatan Tambahan (Opsional)</label>
                <textarea id="catatanTambahan" name="catatan_tambahan" class="form-textarea" style="min-height:76px;" placeholder="Tambahkan catatan lanjutan (akan digabung ke riwayat sesi ini)..."></textarea>
            </div>
        </section>
    </form>
</div>

{{-- Sticky Bottom Action Bar (2 Pilihan Jelas, Grid Anti-Overflow) --}}
<div class="sticky-action-bar">
    <div class="sticky-action-bar-inner is-two-actions">
        <button type="button" id="saveContinueBtn" class="btn btn-tonal">Simpan &amp; Lanjut Nanti</button>
        <button type="button" id="saveFinishBtn" class="btn btn-success">Simpan &amp; Selesai Hari Ini</button>
    </div>
</div>

{{-- Overlay Upload --}}
<div id="uploadOverlay" style="display:none; position:fixed; inset:0; z-index:95; background:rgba(15,23,42,0.72); padding:20px; align-items:center; justify-content:center;">
    <div class="card" style="max-width:380px; width:100%; text-align:center; padding:24px;">
        <h3 id="uploadOverlayTitle" style="margin:0 0 8px;">Menyimpan Lanjutan Pekerjaan...</h3>
        <p id="uploadOverlayDesc" class="muted" style="margin:0 0 14px; font-size:14px;">Mohon tunggu, jangan tutup layar.</p>
        <div class="progress-track" style="margin-bottom:14px;">
            <div id="uploadProgressBar" class="progress-fill" style="width:20%;"></div>
        </div>
        <div id="uploadErrorActions" style="display:none; gap:8px; justify-content:center; flex-wrap:wrap;">
            <a id="reloginUploadBtn" href="{{ route('petugas.login') }}" class="btn btn-primary btn-sm" style="display:none;">Masuk PIN Ulang</a>
            <button type="button" id="reloadUploadBtn" class="btn btn-primary btn-sm" style="display:none;" onclick="window.location.reload()">Muat Ulang Halaman</button>
            <button type="button" id="retryUploadBtn" class="btn btn-primary btn-sm">Coba Kirim Ulang</button>
            <button type="button" id="closeUploadOverlayBtn" class="btn btn-outlined btn-sm">Kembali</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/photo-watermark.js') }}?v={{ filemtime(public_path('js/photo-watermark.js')) }}"></script>
<script>
(function () {
    const JENIS = @json($absensi->jenis_pekerjaan);
    const TANGGAL_KERJA = @json($absensi->tanggal->toDateString());
    const NAMA_PENERIMA = @json($absensi->penerimaBantuan?->nama ?? '');
    const DESA_DEFAULT = @json($setting->desa_default);
    const KEC_DEFAULT = @json($setting->kecamatan_default);
    const GEOCODE_URL = @json(route('petugas.geocode.reverse'));
    const APPEND_URL = @json(route('petugas.absensi.append', $absensi));
    const STAGE_OPTIONS = @json($stageOptions);
    const EXISTING_STAGES = @json($completedStages);
    const SR_PREREQ = STAGE_OPTIONS.slice(0, -1);
    const SERAH_TERIMA = 'Serah Terima';

    let processedPhotos = [];
    let gpsCoords = { lat: null, lng: null };
    let gpsAddress = '';
    let isProcessingPhotos = false;
    let pendingRewatermark = false;
    let lokasiDirtyAfterPhoto = false;
    let isSubmitting = false;
    let lastRequestedSesi = 'berjalan';

    const errBanner = document.getElementById('resumeErrorBanner');
    const saveContinueBtn = document.getElementById('saveContinueBtn');
    const saveFinishBtn = document.getElementById('saveFinishBtn');
    const rewmBtn = document.getElementById('rewatermarkAllBtn');

    function escapeHtml(str) {
        return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function showError(msg) {
        if (!msg) { errBanner.style.display = 'none'; errBanner.textContent = ''; return; }
        errBanner.textContent = msg;
        errBanner.style.display = 'block';
        errBanner.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function getBasketStages(excludeIdx = -1) {
        const list = processedPhotos.filter((_, i) => i !== excludeIdx).map((p) => p.stage).filter(Boolean);
        return STAGE_OPTIONS.filter((opt) => list.includes(opt));
    }

    function canSelectSerahTerima(excludeIdx = -1) {
        if (JENIS !== 'sr') return true;
        const combined = new Set([...EXISTING_STAGES, ...getBasketStages(excludeIdx)]);
        return SR_PREREQ.every((s) => combined.has(s));
    }

    function pickNextStage() {
        const covered = new Set([...EXISTING_STAGES, ...getBasketStages()]);
        if (JENIS === 'sr') {
            const nextP = SR_PREREQ.find((s) => !covered.has(s));
            if (nextP) return nextP;
            if (!covered.has(SERAH_TERIMA)) return SERAH_TERIMA;
            return SR_PREREQ[0];
        }
        return STAGE_OPTIONS.find((s) => !covered.has(s)) || STAGE_OPTIONS[0];
    }

    function updateChecklist() {
        const basket = getBasketStages();
        const merged = STAGE_OPTIONS.filter((s) => EXISTING_STAGES.includes(s) || basket.includes(s));
        const badgeEl = document.getElementById('stageChecklistBadge');
        const fillEl = document.getElementById('stageProgressFill');
        const gridEl = document.getElementById('stageChecklistGrid');
        const lockEl = document.getElementById('serahTerimaLockNote');

        if (JENIS === 'sr') {
            const pct = Math.round((merged.length / STAGE_OPTIONS.length) * 100);
            badgeEl.textContent = `${pct}% (${merged.length}/${STAGE_OPTIONS.length})`;
            badgeEl.className = 'badge ' + (pct >= 100 ? 'badge-selesai' : 'badge-primary');
            fillEl.style.width = `${pct}%`;
            fillEl.className = 'progress-fill' + (pct >= 100 ? ' is-success' : '');

            lockEl.style.display = 'block';
            if (canSelectSerahTerima()) {
                lockEl.style.background = 'var(--tertiary-container)';
                lockEl.style.color = 'var(--on-tertiary-container)';
                lockEl.textContent = 'Tahap 1–4 sudah lengkap. Tahap 5 (Serah Terima) sudah terbuka.';
            } else {
                const missing = SR_PREREQ.filter((s) => !merged.includes(s));
                lockEl.style.background = 'var(--warning-container)';
                lockEl.style.color = 'var(--on-warning-container)';
                lockEl.textContent = `Tahap 5 (Serah Terima) terkunci sebelum tahap 1–4 lengkap. Belum ada: ${missing.join(', ')}.`;
            }
        } else {
            badgeEl.textContent = `${merged.length}/${STAGE_OPTIONS.length} tahap tercatat`;
            badgeEl.className = 'badge ' + (merged.length >= STAGE_OPTIONS.length ? 'badge-selesai' : 'badge-primary');
            lockEl.style.display = 'none';
        }

        gridEl.innerHTML = '';
        STAGE_OPTIONS.forEach((opt, i) => {
            const inDb = EXISTING_STAGES.includes(opt);
            const inBasket = basket.includes(opt);
            const isLocked = JENIS === 'sr' && opt === SERAH_TERIMA && !canSelectSerahTerima() && !inDb;

            let bg = 'var(--surface-container-low)', fg = 'var(--on-surface-variant)', icon = `${i + 1}.`, sub = isLocked ? 'Terkunci' : 'Belum ada';
            if (inDb) { bg = 'var(--tertiary-container)'; fg = 'var(--on-tertiary-container)'; icon = '✓'; sub = 'Tersimpan'; }
            else if (inBasket) { bg = 'var(--primary-container)'; fg = 'var(--on-primary-container)'; icon = '✓'; sub = 'Di foto baru'; }

            const d = document.createElement('div');
            d.style.cssText = `display:flex; align-items:flex-start; gap:7px; padding:8px 10px; border-radius:10px; background:${bg}; color:${fg}; font-size:12px;`;
            d.innerHTML = `<span style="font-weight:800; flex-shrink:0;">${icon}</span><div style="min-width:0; line-height:1.25;"><div style="font-weight:${(inDb||inBasket)?'700':'600'};">${escapeHtml(opt)}</div><div style="font-size:11px; opacity:0.85;">${sub}</div></div>`;
            gridEl.appendChild(d);
        });

        const doneHintEl = document.getElementById('allStagesDoneHint');
        if (doneHintEl) {
            doneHintEl.style.display = merged.length >= STAGE_OPTIONS.length ? 'block' : 'none';
        }
    }

    function useGpsForWatermark() {
        const cb = document.getElementById('useGpsWatermarkCb');
        return cb ? cb.checked : true;
    }

    function dedupeAddress(raw) {
        const stripPref = (s) => String(s || '').trim().replace(/^(?:desa|kelurahan|kel\.?|kecamatan|kec\.?|kabupaten|kab\.?)\s+/i, '').trim();
        const desaClean = stripPref(DESA_DEFAULT || 'Tanjung Makmur');
        const kecClean = stripPref(KEC_DEFAULT || 'Sinar Peninjauan');
        const seen = new Map();
        const out = [];
        String(raw || '').split(',').forEach((part) => {
            let trimmed = part.trim();
            if (!trimmed) return;
            trimmed = trimmed.replace(/\b(?:desa\s+)?marga\s*mulya\b/gi, `Desa ${desaClean}`);
            const core = stripPref(trimmed).toLowerCase() || trimmed.toLowerCase();
            if (seen.has(core)) {
                const idx = seen.get(core);
                if ((core === desaClean.toLowerCase() || core === kecClean.toLowerCase()) && trimmed.length > out[idx].length) {
                    out[idx] = trimmed;
                }
                return;
            }
            seen.set(core, out.length);
            out.push(trimmed);
        });
        return out.join(', ');
    }

    function updateWatermarkPreviewInfo() {
        const el = document.getElementById('watermarkPreviewInfo');
        if (!el) return;
        const lok = (document.getElementById('lokasiInput')?.value || '').trim();
        const useGps = useGpsForWatermark() && Boolean(gpsAddress);
        const fullLok = useGps
            ? dedupeAddress([lok, gpsAddress].filter(Boolean).join(', '))
            : dedupeAddress([lok, `Desa ${DESA_DEFAULT}`, `Kec. ${KEC_DEFAULT}`].filter(Boolean).join(', '));
        el.innerHTML = `<strong>Alamat pada Watermark Foto Baru:</strong> ${escapeHtml(fullLok)}`;
    }

    function buildPhotoMeta(stageName) {
        const useGps = useGpsForWatermark();
        return {
            jenisPekerjaan: JENIS,
            tahapPekerjaan: stageName || pickNextStage(),
            namaPenerima: NAMA_PENERIMA,
            lokasiTitik: (document.getElementById('lokasiInput')?.value || '').trim(),
            gpsAddress: useGps ? (gpsAddress || '') : '',
            desaDefault: DESA_DEFAULT,
            kecamatanDefault: KEC_DEFAULT,
            latitude: useGps ? gpsCoords.lat : null,
            longitude: useGps ? gpsCoords.lng : null,
            tanggalKerja: TANGGAL_KERJA,
        };
    }

    function setBusy(state) {
        isProcessingPhotos = state;
        saveContinueBtn.disabled = state;
        saveFinishBtn.disabled = state;
    }

    async function handleFiles(files) {
        if (!files || files.length === 0) return;
        setBusy(true);
        const queueEl = document.getElementById('photoQueueStatus');
        queueEl.style.display = 'block';
        try {
            const arr = Array.from(files);
            for (let i = 0; i < arr.length; i++) {
                const st = pickNextStage();
                queueEl.textContent = `Memproses foto ${i + 1} dari ${arr.length} (${st})...`;
                const proc = await window.HampPhotoEngine.processSinglePhoto(arr[i], buildPhotoMeta(st));
                processedPhotos.push({
                    sourceFile: arr[i],
                    file: proc.file,
                    previewUrl: proc.previewUrl,
                    sizeKb: proc.sizeKb,
                    stage: st,
                    hasGps: Boolean(useGpsForWatermark() && gpsCoords.lat && gpsCoords.lng),
                });
            }
            renderPreviews();
            updateChecklist();
        } catch (err) {
            showError(err?.message || 'Gagal memproses foto.');
        } finally {
            queueEl.style.display = 'none';
            setBusy(false);
            document.getElementById('cameraInput').value = '';
            document.getElementById('galleryInput').value = '';
        }
    }

    async function enforceSerahTerimaLock() {
        if (JENIS !== 'sr') return;
        for (let i = 0; i < processedPhotos.length; i++) {
            if (processedPhotos[i].stage === SERAH_TERIMA && !canSelectSerahTerima(i)) {
                const fallbackStage = pickNextStage();
                showError(`Tahap Serah Terima dikunci kembali karena dokumentasi tahap 1–4 belum lengkap. Foto baru #${i + 1} dipindahkan ke "${fallbackStage}".`);
                await rewatermarkAt(i, fallbackStage, true);
                break;
            }
        }
    }

    async function rewatermarkAt(index, newStage, skipLockRecheck = false) {
        const item = processedPhotos[index];
        if (!item) return;
        if (JENIS === 'sr' && newStage === SERAH_TERIMA && !canSelectSerahTerima(index)) {
            showError('Tahap Serah Terima belum terbuka sebelum tahap 1–4 lengkap.');
            renderPreviews();
            return;
        }
        setBusy(true);
        const queueEl = document.getElementById('photoQueueStatus');
        queueEl.style.display = 'block';
        queueEl.textContent = `Memperbarui watermark foto #${index + 1}...`;
        try {
            const proc = await window.HampPhotoEngine.processSinglePhoto(item.sourceFile, buildPhotoMeta(newStage));
            URL.revokeObjectURL(item.previewUrl);
            item.file = proc.file;
            item.previewUrl = proc.previewUrl;
            item.sizeKb = proc.sizeKb;
            item.stage = newStage;
            item.hasGps = Boolean(useGpsForWatermark() && gpsCoords.lat && gpsCoords.lng);
            if (!skipLockRecheck) {
                await enforceSerahTerimaLock();
            }
            renderPreviews();
            updateChecklist();
        } catch (err) {
            showError(err?.message || 'Gagal memperbarui watermark.');
        } finally {
            queueEl.style.display = 'none';
            setBusy(false);
        }
    }

    async function rewatermarkAll() {
        if (processedPhotos.length === 0) return;
        if (isProcessingPhotos) {
            pendingRewatermark = true;
            return;
        }
        pendingRewatermark = false;
        lokasiDirtyAfterPhoto = false;
        setBusy(true);
        const queueEl = document.getElementById('photoQueueStatus');
        queueEl.style.display = 'block';
        try {
            for (let i = 0; i < processedPhotos.length; i++) {
                queueEl.textContent = `Memperbarui watermark GPS/lokasi foto ${i + 1}/${processedPhotos.length}...`;
                const item = processedPhotos[i];
                const proc = await window.HampPhotoEngine.processSinglePhoto(item.sourceFile, buildPhotoMeta(item.stage));
                URL.revokeObjectURL(item.previewUrl);
                item.file = proc.file;
                item.previewUrl = proc.previewUrl;
                item.sizeKb = proc.sizeKb;
                item.hasGps = Boolean(useGpsForWatermark() && gpsCoords.lat && gpsCoords.lng);
            }
            renderPreviews();
        } finally {
            queueEl.style.display = 'none';
            setBusy(false);
            if (pendingRewatermark && processedPhotos.length > 0) {
                pendingRewatermark = false;
                rewatermarkAll();
            }
        }
    }

    function renderPreviews() {
        const grid = document.getElementById('photoPreviewGrid');
        const badge = document.getElementById('photoCountBadge');
        const totalKb = processedPhotos.reduce((acc, p) => acc + p.sizeKb, 0);
        const sizeLabel = totalKb >= 1024 ? `${(totalKb / 1024).toFixed(1)} MB` : `${totalKb} KB`;
        badge.textContent = processedPhotos.length > 0 ? `${processedPhotos.length} foto baru ( ±${sizeLabel} )` : '0 foto baru';
        badge.className = 'badge ' + (processedPhotos.length > 0 ? 'badge-primary' : 'badge-neutral');
        rewmBtn.style.display = processedPhotos.length > 0 ? 'inline-flex' : 'none';
        const missingGpsCount = (useGpsForWatermark() && gpsCoords.lat && gpsCoords.lng)
            ? processedPhotos.filter((p) => !p.hasGps).length
            : 0;
        if (missingGpsCount > 0) {
            rewmBtn.textContent = `Perbarui Watermark (${missingGpsCount} belum GPS)`;
            rewmBtn.className = 'btn btn-sm btn-primary';
        } else if (lokasiDirtyAfterPhoto) {
            rewmBtn.textContent = 'Perbarui Watermark (lokasi diubah)';
            rewmBtn.className = 'btn btn-sm btn-primary';
        } else {
            rewmBtn.textContent = 'Perbarui Watermark';
            rewmBtn.className = 'btn btn-sm btn-tonal';
        }

        grid.innerHTML = '';
        processedPhotos.forEach((p, idx) => {
            const wrap = document.createElement('div');
            wrap.className = 'photo-stage-item';
            const allowedSt = canSelectSerahTerima(idx);
            const optsHtml = STAGE_OPTIONS.map((opt, oi) => {
                const locked = JENIS === 'sr' && opt === SERAH_TERIMA && !allowedSt;
                return `<option value="${escapeHtml(opt)}" ${opt === p.stage ? 'selected' : ''} ${locked ? 'disabled' : ''}>${oi + 1}. ${escapeHtml(opt)}${locked ? ' (Terkunci)' : ''}</option>`;
            }).join('');

            wrap.innerHTML = `
                <div class="photo-thumb-card">
                    <img src="${p.previewUrl}" alt="Foto baru ${idx + 1}" style="cursor:pointer;">
                    <span style="position:absolute; left:6px; bottom:6px; background:rgba(0,0,0,0.75); color:#fff; font-size:11px; font-weight:700; padding:2px 6px; border-radius:6px;">${p.sizeKb} KB</span>
                    <button type="button" class="photo-remove-btn" aria-label="Hapus foto">&times;</button>
                </div>
                <div class="photo-stage-footer">
                    <select class="photo-stage-select">${optsHtml}</select>
                </div>
            `;
            wrap.querySelector('img').addEventListener('click', () => window.openPhotoLightbox(p.previewUrl, `${p.stage} (${p.sizeKb} KB)`));
            wrap.querySelector('.photo-remove-btn').addEventListener('click', async () => {
                URL.revokeObjectURL(p.previewUrl);
                processedPhotos.splice(idx, 1);
                await enforceSerahTerimaLock();
                renderPreviews();
                updateChecklist();
            });
            wrap.querySelector('.photo-stage-select').addEventListener('change', (e) => rewatermarkAt(idx, e.target.value));
            grid.appendChild(wrap);
        });
    }

    async function reverseGeocode(lat, lng) {
        const statusEl = document.getElementById('gpsStatusText');
        try {
            const resp = await fetch(`${GEOCODE_URL}?lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}`, { headers: { 'Accept': 'application/json' } });
            const data = await resp.json().catch(() => ({}));
            if (resp.ok && data.ok && data.address) {
                gpsAddress = data.address;
                const correctedNote = data.village_corrected
                    ? ` <span class="badge badge-selesai" style="font-size:11px; margin-left:4px;">Desa otomatis ke ${escapeHtml(DESA_DEFAULT)}</span>`
                    : '';
                statusEl.innerHTML = `<strong>GPS &amp; Alamat Aktif:</strong> ${escapeHtml(gpsAddress)}${correctedNote}`;
                const outWarn = document.getElementById('gpsOutsideWarning');
                const lowerAddr = gpsAddress.toLowerCase();
                const inProjectArea = typeof data.in_project_area === 'boolean'
                    ? data.in_project_area
                    : (lowerAddr.includes((DESA_DEFAULT || '').toLowerCase()) || lowerAddr.includes((KEC_DEFAULT || '').toLowerCase()));
                if (outWarn) {
                    outWarn.style.display = inProjectArea ? 'none' : 'block';
                }
                const gpsCb = document.getElementById('useGpsWatermarkCb');
                if (gpsCb && !inProjectArea) {
                    gpsCb.checked = false;
                    if (processedPhotos.some((p) => p.hasGps)) {
                        updateWatermarkPreviewInfo();
                        rewatermarkAll();
                        return;
                    }
                }
                updateWatermarkPreviewInfo();
                renderPreviews();
                return;
            }
        } catch (_) {}
        statusEl.innerHTML = `<strong>GPS Aktif:</strong> ${lat.toFixed(5)}, ${lng.toFixed(5)}`;
    }

    function fetchGps() {
        const statusEl = document.getElementById('gpsStatusText');
        if (!navigator.geolocation) { statusEl.textContent = 'Perangkat tidak mendukung GPS.'; return; }
        statusEl.textContent = 'Mengambil koordinat GPS & nama jalan...';
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                gpsCoords.lat = pos.coords.latitude;
                gpsCoords.lng = pos.coords.longitude;
                document.getElementById('latInput').value = gpsCoords.lat.toFixed(7);
                document.getElementById('lngInput').value = gpsCoords.lng.toFixed(7);
                reverseGeocode(gpsCoords.lat, gpsCoords.lng);
            },
            () => { statusEl.textContent = 'GPS belum aktif. Watermark memakai lokasi teks & waktu.'; },
            { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 }
        );
    }

    async function submitResume(targetSesi) {
        if (isSubmitting || isProcessingPhotos) return;
        lastRequestedSesi = targetSesi;
        document.getElementById('statusSesiInput').value = targetSesi;

        const checkedPetugas = Array.from(document.querySelectorAll('.petugas-checkbox:checked')).map((cb) => cb.value);
        if (checkedPetugas.length === 0) {
            showError('Minimal 1 petugas harus tercentang hadir.');
            return;
        }

        isSubmitting = true;
        saveContinueBtn.disabled = true;
        saveFinishBtn.disabled = true;
        showError('');

        const overlay = document.getElementById('uploadOverlay');
        const titleEl = document.getElementById('uploadOverlayTitle');
        const descEl = document.getElementById('uploadOverlayDesc');
        const barEl = document.getElementById('uploadProgressBar');
        const errActions = document.getElementById('uploadErrorActions');

        overlay.style.display = 'flex';
        errActions.style.display = 'none';
        titleEl.textContent = targetSesi === 'selesai_hari_ini' ? 'Menyimpan & Menutup Sesi Hari Ini...' : 'Menyimpan Foto Lanjutan...';
        descEl.textContent = processedPhotos.length > 0 ? `Mengunggah ${processedPhotos.length} foto baru...` : 'Memperbarui status sesi pekerjaan...';
        barEl.style.width = '40%';

        const formData = new FormData(document.getElementById('resumeForm'));
        if (!useGpsForWatermark()) {
            formData.set('latitude', '');
            formData.set('longitude', '');
        }
        formData.delete('petugas_ids[]');
        checkedPetugas.forEach((id) => formData.append('petugas_ids[]', id));
        processedPhotos.forEach((p) => {
            formData.append('photos[]', p.file, p.file.name);
            formData.append('photo_stages[]', p.stage || '');
        });

        try {
            const resp = await fetch(APPEND_URL, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: formData,
            });
            barEl.style.width = '85%';
            const data = await resp.json().catch(() => null);
            if (resp.status === 401 || (data && data.code === 'SESSION_EXPIRED')) {
                const err = new Error(data?.message || 'Sesi PIN Anda telah berakhir atau PIN diubah Admin. Silakan masuk PIN kembali.');
                err.kind = 'auth';
                err.loginUrl = data?.login_url || @json(route('petugas.login'));
                throw err;
            }
            if (resp.status === 419) {
                const err = new Error('Halaman terlalu lama terbuka (token keamanan kedaluwarsa). Muat ulang halaman lalu kirim kembali.');
                err.kind = 'csrf';
                throw err;
            }
            if (resp.status === 413) {
                throw new Error('Total ukuran foto terlalu besar untuk sekali kirim. Kurangi jumlah foto lalu lanjutkan bertahap.');
            }
            if (!resp.ok || !data || data.ok !== true) {
                const firstErr = data?.errors ? Object.values(data.errors)[0][0] : (data?.message || 'Gagal menyimpan.');
                throw new Error(firstErr);
            }
            barEl.style.width = '100%';
            processedPhotos = [];
            window.location.href = data.redirect_url || @json(route('petugas.daftar', ['tab' => 'pekerjaan']));
        } catch (err) {
            isSubmitting = false;
            saveContinueBtn.disabled = false;
            saveFinishBtn.disabled = false;
            titleEl.textContent = err?.kind === 'auth' ? 'Sesi PIN Berakhir' : 'Pengiriman Terganggu';
            descEl.textContent = err?.message || 'Koneksi terputus.';
            barEl.style.width = '100%';
            const reloginBtn = document.getElementById('reloginUploadBtn');
            const reloadBtn = document.getElementById('reloadUploadBtn');
            const retryBtn = document.getElementById('retryUploadBtn');
            if (reloginBtn) {
                reloginBtn.style.display = err?.kind === 'auth' ? 'inline-flex' : 'none';
                if (err?.loginUrl) reloginBtn.href = err.loginUrl;
            }
            if (reloadBtn) reloadBtn.style.display = err?.kind === 'csrf' ? 'inline-flex' : 'none';
            if (retryBtn) retryBtn.style.display = (err?.kind === 'auth' || err?.kind === 'csrf') ? 'none' : 'inline-flex';
            errActions.style.display = 'flex';
        }
    }

    document.getElementById('cameraBtn')?.addEventListener('click', () => document.getElementById('cameraInput').click());
    document.getElementById('galleryBtn')?.addEventListener('click', () => document.getElementById('galleryInput').click());
    document.getElementById('cameraInput')?.addEventListener('change', (e) => handleFiles(e.target.files));
    document.getElementById('galleryInput')?.addEventListener('change', (e) => handleFiles(e.target.files));
    document.getElementById('retryGpsBtn')?.addEventListener('click', fetchGps);
    document.getElementById('useGpsWatermarkCb')?.addEventListener('change', () => {
        updateWatermarkPreviewInfo();
        if (processedPhotos.length > 0 && !isProcessingPhotos) {
            rewatermarkAll();
        } else {
            renderPreviews();
        }
    });
    document.getElementById('lokasiInput')?.addEventListener('input', () => {
        updateWatermarkPreviewInfo();
        if (processedPhotos.length > 0) {
            lokasiDirtyAfterPhoto = true;
            renderPreviews();
        }
    });
    rewmBtn?.addEventListener('click', rewatermarkAll);
    saveContinueBtn?.addEventListener('click', () => submitResume('berjalan'));
    saveFinishBtn?.addEventListener('click', () => submitResume('selesai_hari_ini'));
    document.getElementById('retryUploadBtn')?.addEventListener('click', () => submitResume(lastRequestedSesi));
    document.getElementById('closeUploadOverlayBtn')?.addEventListener('click', () => { document.getElementById('uploadOverlay').style.display = 'none'; });

    document.querySelectorAll('.petugas-checkbox').forEach((cb) => {
        cb.addEventListener('change', () => {
            cb.closest('.petugas-card')?.classList.toggle('is-selected', cb.checked);
        });
    });

    window.addEventListener('beforeunload', (e) => {
        if (processedPhotos.length > 0 && !isSubmitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    updateChecklist();
    updateWatermarkPreviewInfo();
    fetchGps();
})();
</script>
@endpush
