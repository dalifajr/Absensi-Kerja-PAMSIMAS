@php($showBottomNav = false)
@extends('layouts.app')

@section('title', 'Input Absensi & Dokumentasi - HAMP 2026')

@section('content')
<div class="stack" style="padding-bottom: 108px;">
    <div>
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
            <h1 class="page-title" style="margin:0;">Input Absensi Kerja</h1>
            <a href="{{ route('petugas.daftar') }}" class="btn btn-outlined btn-sm">Batal</a>
        </div>
        <p class="page-subtitle" id="stepSubtitle">Langkah 1: Pilih petugas yang hadir dan jenis pekerjaan</p>
    </div>

    {{-- Indikator Langkah --}}
    <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:6px;" aria-label="Progres Langkah">
        <div id="pillStep1" style="height:6px; border-radius:4px; background:var(--primary);"></div>
        <div id="pillStep2" style="height:6px; border-radius:4px; background:var(--surface-container-highest);"></div>
        <div id="pillStep3" style="height:6px; border-radius:4px; background:var(--surface-container-highest);"></div>
    </div>

    {{-- Error Banner Async --}}
    <div id="wizardErrorBanner" class="alert alert-error" style="display:none;" role="alert"></div>

    {{-- Pita Ringkas Mode Cepat (Tampil pada Langkah 2/3 saat absensi hari ini sudah tercatat) --}}
    <div id="expressAttendanceBar" class="card-tonal" style="display:none; padding:10px 12px; border:1px solid #bfd3f2;">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
            <div style="min-width:0; flex:1; font-size:12.5px;">
                <strong style="color:var(--primary);" id="expressTeamSummary">Tim Hari Ini</strong>
                <div class="muted" style="font-size:11.5px; margin-top:2px;" id="expressTeamNames"></div>
            </div>
            <div style="display:flex; gap:6px; flex-wrap:wrap; flex-shrink:0;">
                <button type="button" id="expressSwitchJenisBtn" class="btn btn-tonal btn-sm" style="min-height:34px; font-size:12px; padding:0 10px;">Ganti ke Pipa</button>
                <button type="button" id="expressEditTeamBtn" class="btn btn-outlined btn-sm" style="min-height:34px; font-size:12px; padding:0 10px;">Ubah Tim / Tgl</button>
            </div>
        </div>
    </div>

    {{-- Kartu Cepat: Pekerjaan Sedang Berjalan Hari Ini (Otomatis disembunyikan di Langkah 3 agar foto tidak terganggu) --}}
    <div id="runningSessionsWrapper" class="stack" style="gap:10px;">
        @if($activeTodaySessions->isNotEmpty())
            <details id="activeSessionsDetails" class="card" style="border-color:var(--primary); background:var(--surface-container-lowest); padding:14px;" {{ ($isNextRelay ?? false) ? '' : 'open' }}>
                <summary style="cursor:pointer; list-style:none; display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                    <span class="section-title" style="margin:0; color:var(--primary);">Lanjutkan Pekerjaan Berjalan Hari Ini ({{ $activeTodaySessions->count() }})</span>
                    <span class="badge badge-progres">Tanpa Absen Ulang</span>
                </summary>
                <div class="stack" style="gap:8px; margin-top:10px;">
                    @foreach($activeTodaySessions as $sess)
                        <div class="card-tonal" style="padding:10px 12px;">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; flex-wrap:wrap;">
                                <div>
                                    <span class="badge {{ $sess->isSr() ? 'badge-primary' : 'badge-neutral' }}">{{ $sess->jenisLabel() }}</span>
                                    <strong style="margin-left:4px; font-size:14px;">
                                        {{ $sess->penerimaBantuan?->nama ?? ($sess->lokasi_titik ?: 'Jalur Pipa') }}
                                    </strong>
                                    <div class="muted" style="font-size:12px; margin-top:2px;">
                                        Tahap: {{ implode(', ', $sess->allTahap()) ?: '-' }} &middot; {{ $sess->fotoKegiatan->count() }} foto &middot; {{ $sess->petugas->count() }} petugas
                                    </div>
                                </div>
                            </div>
                            <div style="display:flex; gap:8px; margin-top:8px; flex-wrap:wrap;">
                                <a href="{{ route('petugas.absensi.resume', $sess) }}" class="btn btn-primary btn-sm" style="flex:1;">+ Lanjutkan Foto</a>
                                <form method="POST" action="{{ route('petugas.absensi.selesai', $sess) }}" onsubmit="return confirm('Tandai pekerjaan ini Selesai untuk Hari Ini?')" style="margin:0; flex:1;">
                                    @csrf
                                    <button type="submit" class="btn btn-success btn-sm btn-full">Selesai Hari Ini</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="muted" style="font-size:12px; margin-top:8px;">Atau isi formulir di bawah ini untuk memulai <strong>pekerjaan baru</strong> lainnya hari ini.</div>
            </details>
        @endif

        @if($staleRunningSessions->isNotEmpty())
            <div class="alert alert-warning" style="font-size:13px; margin-bottom:0;">
                <div style="font-weight:700; margin-bottom:6px;">Ada {{ $staleRunningSessions->count() }} sesi pekerjaan hari sebelumnya yang belum ditutup:</div>
                <div class="stack" style="gap:6px;">
                    @foreach($staleRunningSessions as $stale)
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                            <span>{{ $stale->tanggal->translatedFormat('d M Y') }} &mdash; <strong>{{ $stale->penerimaBantuan?->nama ?? ($stale->lokasi_titik ?: $stale->jenisLabel()) }}</strong></span>
                            <form method="POST" action="{{ route('petugas.absensi.selesai', $stale) }}" style="margin:0;">
                                @csrf
                                <button type="submit" class="btn btn-tonal btn-sm" style="min-height:34px; font-size:12px;">Tandai Selesai</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <form id="absensiWizardForm" method="POST" action="{{ route('petugas.absensi.store') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="idempotency_key" id="idempotencyKey" value="{{ $idempotencyKey }}">
        <input type="hidden" name="latitude" id="latInput" value="">
        <input type="hidden" name="longitude" id="lngInput" value="">
        <input type="hidden" name="status_sesi" id="statusSesiInput" value="selesai_hari_ini">

        {{-- ==================== LANGKAH 1: TIM & JENIS PEKERJAAN ==================== --}}
        <section id="step1Section" class="stack">
            <div class="card">
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="tanggalInput">Tanggal Pekerjaan</label>
                    <input id="tanggalInput" type="date" name="tanggal" max="{{ now()->toDateString() }}" class="form-control" value="{{ old('tanggal', $workDate ?? now()->toDateString()) }}" required>
                </div>
                <div id="backdateNoticeBox" class="alert alert-info" style="display:none; font-size:12px; margin-top:8px; margin-bottom:0; padding:8px 10px;"></div>
            </div>

            <div class="card">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
                    <div>
                        <h2 class="section-title" style="margin:0;">Petugas yang Hadir</h2>
                        <div class="muted" style="font-size:13px;" id="hadirCounterText">
                            @if($smartDefaultFromToday)
                                Disamakan dengan laporan terakhir hari ini. Ubah jika ada perubahan kehadiran.
                            @else
                                Semua petugas tercentang otomatis. Lepas centang jika ada yang tidak masuk.
                            @endif
                        </div>
                    </div>
                    <div style="display:flex; gap:6px;">
                        <button type="button" id="selectAllPetugasBtn" class="btn btn-tonal btn-sm">Semua</button>
                        <button type="button" id="clearAllPetugasBtn" class="btn btn-outlined btn-sm">Reset</button>
                    </div>
                </div>

                @if($smartDefaultFromToday)
                    <div class="alert alert-info" style="font-size:12px; padding:8px 10px; margin-bottom:10px;">
                        <strong>Pengaman HOK Aktif:</strong> Daftar hadir otomatis mengikuti absensi terakhir hari ini agar pekerja yang tidak masuk tidak tanpa sengaja ikut tercentang.
                    </div>
                @endif

                @if($petugasList->isEmpty())
                    <div class="empty-state">Belum ada petugas aktif. Hubungi Admin untuk menambahkan petugas.</div>
                @else
                    <div class="grid-2" id="petugasListGrid">
                        @foreach($petugasList as $p)
                            @php($isDefaultChecked = in_array($p->id, $defaultPetugasIds, true))
                            <label class="check-card {{ $isDefaultChecked ? 'is-selected' : '' }} petugas-card" data-name="{{ $p->nama }}">
                                <input type="checkbox" name="petugas_ids[]" value="{{ $p->id }}" class="petugas-checkbox" {{ $isDefaultChecked ? 'checked' : '' }}>
                                <div style="min-width:0;">
                                    <div style="font-weight:700; font-size:15px;">{{ $p->nama }}</div>
                                    <div class="muted" style="font-size:12px;">{{ $p->jabatan ?: 'Petugas Lapangan' }}</div>
                                </div>
                            </label>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="card">
                <h2 class="section-title">Jenis Pekerjaan</h2>
                @php($initJenis = old('jenis_pekerjaan', $initialJenis ?? 'sr'))
                <div class="grid-2">
                    <label class="check-card {{ $initJenis === 'sr' ? 'is-selected' : '' }} jenis-card" data-jenis="sr">
                        <input type="radio" name="jenis_pekerjaan" value="sr" {{ $initJenis === 'sr' ? 'checked' : '' }}>
                        <div>
                            <div style="font-weight:700; font-size:15px;">Pemasangan SR</div>
                            <div class="muted" style="font-size:12px;">Lanjut pilih penerima manfaat &amp; upload foto (disarankan min. 5 foto)</div>
                        </div>
                    </label>
                    <label class="check-card {{ $initJenis === 'pipa' ? 'is-selected' : '' }} jenis-card" data-jenis="pipa">
                        <input type="radio" name="jenis_pekerjaan" value="pipa" {{ $initJenis === 'pipa' ? 'checked' : '' }}>
                        <div>
                            <div style="font-weight:700; font-size:15px;">Pemasangan Jalur Pipa</div>
                            <div class="muted" style="font-size:12px;">Langsung menuju upload foto pekerjaan jalur pipa</div>
                        </div>
                    </label>
                </div>
            </div>
        </section>

        {{-- ==================== LANGKAH 2: PILIH PENERIMA MANFAAT (KHUSUS SR) ==================== --}}
        <section id="step2Section" class="stack" style="display:none;">
            <div class="card">
                <div style="display:flex; justify-content:space-between; align-items:baseline; gap:8px; flex-wrap:wrap; margin-bottom:8px;">
                    <h2 class="section-title" style="margin:0;">Pilih Penerima Manfaat SR</h2>
                    <span class="muted" style="font-size:11.5px;">Ketuk nama untuk langsung foto</span>
                </div>

                <div class="form-group">
                    <input id="penerimaSearchInput" type="search" enterkeyhint="search" class="form-control" placeholder="Ketik nama penerima manfaat atau nomor...">
                </div>

                <div class="chip-row" style="margin-bottom:12px;" id="penerimaStatusChips">
                    <button type="button" class="chip is-active" data-filter="all">Semua</button>
                    <button type="button" class="chip" data-filter="belum">Belum</button>
                    <button type="button" class="chip" data-filter="progres">Progres</button>
                    <button type="button" class="chip" data-filter="selesai">Selesai</button>
                </div>

                <input type="hidden" name="penerima_bantuan_id" id="selectedPenerimaId" value="{{ $preselectedPenerimaId ?? '' }}">

                {{-- Kartu Penerima Terpilih --}}
                <div id="selectedPenerimaBox" class="alert alert-info" style="display:none; margin-bottom:12px;">
                    <div style="font-size:12px; opacity:0.85;">Penerima Manfaat Terpilih:</div>
                    <div id="selectedPenerimaName" style="font-size:16px; font-weight:800;"></div>
                    <div id="selectedPenerimaMeta" style="font-size:13px;"></div>
                    <div id="selectedPenerimaResumeBox" style="display:none; margin-top:10px; padding-top:8px; border-top:1px solid rgba(11,87,208,0.2);">
                        <div style="font-size:12px; font-weight:700; margin-bottom:6px;">Penerima ini sudah memiliki sesi Sedang Berjalan hari ini:</div>
                        <a id="selectedPenerimaResumeLink" href="#" class="btn btn-primary btn-sm">+ Lanjutkan Sesi Berjalan (Tanpa Buat Laporan Ganda)</a>
                    </div>
                </div>

                <div id="penerimaResultsList" class="stack" style="max-height: 360px; overflow-y: auto; padding-right: 4px;"></div>
            </div>
        </section>

        {{-- ==================== LANGKAH 3: DOKUMENTASI FOTO & KONFIRMASI ==================== --}}
        <section id="step3Section" class="stack" style="display:none;">
            {{-- Kartu Ringkas Penerima Terpilih + Patokan Lokasi (Khusus SR) --}}
            <div id="srStep3InfoCard" class="card" style="display:none; border-color:#bfd3f2;">
                <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
                    <div style="min-width:0; flex:1;">
                        <div class="muted" style="font-size:11.5px; font-weight:700;">PENERIMA MANFAAT SR</div>
                        <div id="step3PenerimaName" style="font-size:16px; font-weight:800;">-</div>
                        <div id="step3PenerimaMeta" class="muted" style="font-size:12px;"></div>
                    </div>
                    <button type="button" id="changePenerimaBtn" class="btn btn-outlined btn-sm" style="min-height:34px; font-size:12px;">Ganti Penerima</button>
                </div>
                <div id="step3AlreadyTodayBanner" class="alert alert-warning" style="display:none; font-size:12px; padding:8px 10px; margin-bottom:10px;">
                    <strong>Info:</strong> Penerima ini sudah memiliki laporan pada tanggal terpilih. Lanjutkan bila memang ingin menambah dokumentasi tahap lanjutan, atau klik <strong>Ganti Penerima</strong> untuk memilih titik berikutnya.
                </div>
                <div id="step3CompletedBanner" class="alert alert-success" style="display:none; font-size:12px; padding:8px 10px; margin-bottom:10px;">
                    <strong>Status 100% Selesai:</strong> Seluruh 5 tahap SR penerima ini sudah tercatat lengkap. Hanya lanjutkan jika memang perlu menambah foto dokumentasi tambahan.
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="srLokasiInput">Patokan / Lokasi Titik (Opsional untuk Watermark)</label>
                    <input id="srLokasiInput" type="text" class="form-control" placeholder="Contoh: Dusun II RT 03 dekat Masjid">
                </div>
            </div>
            {{-- Input Tambahan Khusus Jalur Pipa --}}
            <div id="pipaFieldsCard" class="card" style="display:none;">
                <h2 class="section-title">Detail Lokasi Pemasangan Jalur Pipa</h2>
                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="pipaLokasiInput">Lokasi / Segmen Jalur Pipa (untuk Watermark)</label>
                        <input id="pipaLokasiInput" type="text" list="recentPipaSegments" class="form-control" placeholder="Contoh: Jalur Utama Dusun I - RT 02">
                        <datalist id="recentPipaSegments">
                            @foreach($recentPipaSegments as $seg)
                                <option value="{{ $seg }}"></option>
                            @endforeach
                        </datalist>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="panjangPipaInput">Panjang Pipa Terpasang (Meter, Opsional)</label>
                        <input id="panjangPipaInput" type="number" name="panjang_pipa_meter" inputmode="decimal" step="any" min="0" class="form-control" placeholder="Contoh: 120">
                        <div class="form-help">Tip anti-hitung ganda: Bila akan dilanjutkan 1 jam lagi, klik <strong>Simpan &amp; Lanjutkan Nanti</strong> lalu isi/perbarui panjang meter pada sesi yang sama.</div>
                    </div>
                </div>
            </div>

            {{-- Input hidden lokasi gabungan & patokan manual terpisah --}}
            <input type="hidden" name="lokasi_titik" id="lokasiTitikFinal" value="">
            <input type="hidden" name="lokasi_manual" id="lokasiManualInput" value="">

            {{-- Informasi Kelengkapan Dokumen Tahapan (Read-Only Checklist, Tanpa Dropdown) --}}
            <div class="card" id="stageChecklistCard">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
                    <h2 class="section-title" style="margin:0;" id="stageChecklistTitle">Kelengkapan Dokumentasi Tahapan</h2>
                    <span id="stageChecklistBadge" class="badge badge-primary">0%</span>
                </div>
                <div id="stageProgressTrack" class="progress-track" style="margin-bottom:10px; display:none;">
                    <div id="stageProgressFill" class="progress-fill" style="width:0%;"></div>
                </div>
                <div id="stageChecklistGrid" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:6px;"></div>
                <div id="serahTerimaLockNote" style="display:none; margin-top:10px; font-size:12px; font-weight:600; padding:8px 10px; border-radius:8px;"></div>
                <div id="allStagesDoneHint" class="alert alert-success" style="display:none; margin:10px 0 0; font-size:12px;">
                    Seluruh tahapan dokumentasi sudah lengkap! Disarankan menekan tombol hijau <strong>Simpan &amp; Selesai Hari Ini</strong> di bawah.
                </div>
            </div>

            {{-- Kartu Upload Foto & Auto-Watermark --}}
            <div class="card">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:8px; flex-wrap:wrap;">
                    <h2 class="section-title" style="margin:0;">Foto Dokumentasi Kegiatan</h2>
                    <span id="photoCountBadge" class="badge badge-neutral">0 foto</span>
                </div>

                {{-- Status GPS untuk Watermark + Sakelar GPS Luar Desa --}}
                <div class="card-tonal" style="margin-bottom:12px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                        <div style="font-size:13px;" id="gpsStatusText">
                            Mencari lokasi GPS perangkat untuk watermark foto...
                        </div>
                        <div style="display:flex; gap:6px; flex-wrap:wrap;">
                            <button type="button" id="retryGpsBtn" class="btn btn-outlined btn-sm" style="min-height:36px; font-size:12px;">Perbarui GPS</button>
                            <button type="button" id="rewatermarkAllBtn" class="btn btn-tonal btn-sm" style="min-height:36px; font-size:12px; display:none;">Perbarui Watermark</button>
                        </div>
                    </div>
                    <label style="display:flex; align-items:center; gap:8px; margin-top:8px; padding-top:8px; border-top:1px solid var(--outline-variant); font-size:12px; cursor:pointer;">
                        <input type="checkbox" id="useGpsWatermarkCb" checked style="width:18px; height:18px; accent-color:var(--primary);">
                        <span>Sertakan alamat &amp; koordinat GPS perangkat di watermark (lepas jika unggah galeri dari luar desa)</span>
                    </label>
                    <div id="gpsOutsideWarning" class="alert alert-warning" style="display:none; margin:8px 0 0; font-size:12px; padding:8px 10px;">
                        Lokasi GPS perangkat terdeteksi di luar <strong>Desa {{ $setting->desa_default }} / Kec. {{ $setting->kecamatan_default }}</strong>. Lepas centang GPS di atas bila sedang mengunggah foto dari lokasi lain agar alamat watermark tetap memakai lokasi proyek.
                    </div>
                </div>

                {{-- Peringatan Soft Validation (< 5 foto untuk SR) --}}
                <div id="srPhotoWarning" class="alert alert-warning" style="display:none;">
                    Foto dokumentasi SR masih sedikit (<strong id="srPhotoWarningCount">0</strong>/5 disarankan). Anda tetap dapat menyimpan laporan, namun disarankan melengkapi minimal 5 foto.
                </div>

                <div id="srPhotoGood" class="alert alert-success" style="display:none;">
                    Jumlah foto dokumentasi SR sudah memenuhi saran minimal 5 foto.
                </div>

                {{-- Pratinjau Lokasi Watermark Aktif --}}
                <div id="watermarkPreviewInfo" class="card-tonal" style="margin-bottom:10px; font-size:13px;"></div>

                {{-- 2 Tombol Besar Terpisah: Kamera Langsung vs Galeri --}}
                <div class="grid-2" style="margin-bottom:12px;">
                    <button type="button" id="cameraBtn" class="btn btn-primary btn-full">
                        Ambil dari Kamera
                    </button>
                    <button type="button" id="galleryBtn" class="btn btn-tonal btn-full">
                        Pilih dari Galeri
                    </button>
                </div>

                <input type="file" id="cameraInput" accept="image/*" capture="environment" style="display:none;">
                <input type="file" id="galleryInput" accept="image/*" multiple style="display:none;">

                {{-- Progres Antrean Kompresi & Watermark --}}
                <div id="photoQueueStatus" class="alert alert-info" style="display:none;"></div>

                {{-- Preview Grid Foto Ber-Watermark --}}
                <div id="photoPreviewGrid" class="photo-grid"></div>
                <p class="form-help" style="margin-top:8px;">
                    Setiap foto otomatis dikompresi (hemat kuota) dan diberi watermark berisi nama penerima, lokasi titik pemasangan, koordinat GPS, serta tanggal dan jam.
                </p>
            </div>

            {{-- Catatan Tambahan (Opsional) --}}
            <div class="card">
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="detailKegiatanInput">Catatan Tambahan Lapangan (Opsional)</label>
                    <textarea id="detailKegiatanInput" name="detail_kegiatan" class="form-textarea" placeholder="Tambahkan catatan khusus jika ada (boleh dikosongkan karena tahap pekerjaan sudah dipilih pada masing-masing foto di atas)..."></textarea>
                </div>
            </div>

            {{-- Mode Estafet Multi-Titik Harian --}}
            <label class="check-card" style="padding:11px 13px; background:var(--surface-container-lowest);">
                <input type="checkbox" id="continueNextCb" name="continue_next" value="1">
                <div style="min-width:0;">
                    <div style="font-weight:700; font-size:13.5px;">Setelah simpan, langsung input titik pekerjaan berikutnya</div>
                    <div class="muted" style="font-size:12px;">Centang bila tim hari ini mengerjakan lebih dari 1 titik SR agar tidak perlu kembali ke daftar dulu.</div>
                </div>
            </label>

            {{-- Kotak Konfirmasi Kehadiran Anti-Salah Bayar HOK --}}
            <div class="card" style="background:var(--primary-container); border-color:#a8c7fa;">
                <h2 class="section-title" style="color:var(--on-primary-container); margin-bottom:6px;">Konfirmasi Kehadiran &amp; Pekerjaan</h2>
                <div id="confirmSummaryBox" style="font-size:14px; color:var(--on-primary-container);"></div>
            </div>
        </section>
    </form>
</div>

{{-- Sticky Bottom Action Bar (Thumb-Zone) --}}
<div class="sticky-action-bar">
    <div id="stickyActionInner" class="sticky-action-bar-inner">
        <button type="button" id="prevStepBtn" class="btn btn-outlined" aria-label="Kembali" style="display:none; min-width:92px;">Kembali</button>
        <button type="button" id="nextStepBtn" class="btn btn-primary" style="flex:1;">Lanjut</button>
        <button type="button" id="submitContinueBtn" class="btn btn-tonal" style="display:none;">Simpan &amp; Lanjut Nanti</button>
        <button type="button" id="submitWizardBtn" class="btn btn-success" style="display:none;">Simpan &amp; Selesai Hari Ini</button>
    </div>
</div>

{{-- Overlay Upload Progres & Retry saat Sinyal Putus --}}
<div id="uploadOverlay" style="display:none; position:fixed; inset:0; z-index:95; background:rgba(15,23,42,0.72); padding:20px; align-items:center; justify-content:center;">
    <div class="card" style="max-width:380px; width:100%; text-align:center; padding:24px;">
        <h3 id="uploadOverlayTitle" style="margin:0 0 8px;">Mengirim Absensi &amp; Foto...</h3>
        <p id="uploadOverlayDesc" class="muted" style="margin:0 0 14px; font-size:14px;">Mohon tunggu, jangan tutup layar.</p>
        <div class="progress-track" style="margin-bottom:14px;">
            <div id="uploadProgressBar" class="progress-fill" style="width:15%;"></div>
        </div>
        <div id="uploadErrorActions" style="display:none; gap:8px; justify-content:center; flex-wrap:wrap;">
            <a id="reloginUploadBtn" href="{{ route('petugas.login') }}" class="btn btn-primary btn-sm" style="display:none;">Masuk PIN Ulang</a>
            <button type="button" id="reloadUploadBtn" class="btn btn-primary btn-sm" style="display:none;" onclick="window.location.reload()">Muat Ulang Halaman</button>
            <button type="button" id="retryUploadBtn" class="btn btn-primary btn-sm">Coba Kirim Ulang</button>
            <button type="button" id="closeUploadOverlayBtn" class="btn btn-outlined btn-sm">Kembali ke Form</button>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/photo-watermark.js') }}?v={{ filemtime(public_path('js/photo-watermark.js')) }}"></script>
<script>
(function () {
    const PENERIMA_DATA = @json($penerimaPayload);
    const TAHAP_SR_OPTIONS = @json($tahapSrOptions);
    const TAHAP_PIPA_OPTIONS = @json($tahapPipaOptions);
    const GEOCODE_URL = @json(route('petugas.geocode.reverse'));
    const DESA_DEFAULT = @json($setting->desa_default);
    const KEC_DEFAULT = @json($setting->kecamatan_default);
    const PRESELECTED_ID = @json($preselectedPenerimaId);
    const SMART_DEFAULT_TODAY = @json($smartDefaultFromToday);
    const WORK_DATE = @json($workDate ?? now()->toDateString());
    const INITIAL_JENIS = @json($initialJenis ?? 'sr');
    const IS_NEXT_RELAY = @json($isNextRelay ?? false);
    const RECENT_DATE_TEAMS = @json($recentDateTeams ?? []);
    const TODAY_SESSION_COUNT = @json($todaySessionCount ?? 0);
    const TODAY_DATE = @json(now()->toDateString());
    const DRAFT_KEY = 'hamp_absensi_draft_v3';

    let currentStep = 1;
    let statusFilter = 'all';
    let selectedPenerima = null;
    let processedPhotos = []; // [{ sourceFile, file, previewUrl, sizeKb, stage, hasGps }]
    let gpsCoords = { lat: null, lng: null };
    let gpsAddress = '';
    let gpsFetchedOnce = false;
    let petugasEditedByUser = false;
    let needsPhotoRewatermark = false;
    let pendingRewatermark = false;
    let lokasiDirtyAfterPhoto = false;
    let lastTanggalVal = (document.getElementById('tanggalInput')?.value || WORK_DATE);
    let isProcessingPhotos = false;
    let isSubmitting = false;
    let lastRequestedSesi = 'selesai_hari_ini';

    const step1 = document.getElementById('step1Section');
    const step2 = document.getElementById('step2Section');
    const step3 = document.getElementById('step3Section');
    const prevBtn = document.getElementById('prevStepBtn');
    const nextBtn = document.getElementById('nextStepBtn');
    const submitContinueBtn = document.getElementById('submitContinueBtn');
    const submitBtn = document.getElementById('submitWizardBtn');
    const rewmAllBtn = document.getElementById('rewatermarkAllBtn');
    const errBanner = document.getElementById('wizardErrorBanner');

    function showError(msg) {
        if (!msg) {
            errBanner.style.display = 'none';
            errBanner.textContent = '';
            return;
        }
        errBanner.textContent = msg;
        errBanner.style.display = 'block';
        errBanner.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function getJenis() {
        return document.querySelector('input[name="jenis_pekerjaan"]:checked')?.value || 'sr';
    }

    function getSelectedPetugas() {
        const checked = [];
        const unchecked = [];
        document.querySelectorAll('.petugas-card').forEach((card) => {
            const cb = card.querySelector('.petugas-checkbox');
            const name = card.dataset.name;
            if (cb.checked) checked.push({ id: cb.value, name });
            else unchecked.push({ id: cb.value, name });
        });
        return { checked, unchecked };
    }

    function updatePetugasSummary() {
        const { checked, unchecked } = getSelectedPetugas();
        const total = checked.length + unchecked.length;
        document.getElementById('hadirCounterText').innerHTML =
            `<strong>Hadir: ${checked.length} dari ${total} petugas</strong>` +
            (unchecked.length > 0 ? ` &middot; Tidak hadir: ${unchecked.map(u => u.name).join(', ')}` : ' (Semua hadir)');

        document.querySelectorAll('.petugas-card').forEach((card) => {
            card.classList.toggle('is-selected', card.querySelector('.petugas-checkbox').checked);
        });
        saveDraft();
    }

    document.querySelectorAll('.petugas-checkbox').forEach((cb) => {
        cb.addEventListener('change', () => {
            petugasEditedByUser = true;
            updatePetugasSummary();
        });
    });

    document.getElementById('selectAllPetugasBtn')?.addEventListener('click', () => {
        petugasEditedByUser = true;
        document.querySelectorAll('.petugas-checkbox').forEach((cb) => { cb.checked = true; });
        updatePetugasSummary();
    });

    document.getElementById('clearAllPetugasBtn')?.addEventListener('click', () => {
        petugasEditedByUser = true;
        document.querySelectorAll('.petugas-checkbox').forEach((cb) => { cb.checked = false; });
        updatePetugasSummary();
    });

    document.querySelectorAll('input[name="jenis_pekerjaan"]').forEach((r) => {
        r.addEventListener('change', () => {
            document.querySelectorAll('.jenis-card').forEach((c) => {
                c.classList.toggle('is-selected', c.querySelector('input').checked);
            });
            // Jika petugas sempat mengunggah foto lalu berpindah SR <-> Pipa, selaraskan tahap & tandai re-watermark wajib
            const allowed = getStageOptions();
            if (processedPhotos.length > 0) {
                processedPhotos.forEach((p, idx) => {
                    if (!allowed.includes(p.stage)) {
                        p.stage = allowed[idx % allowed.length] || allowed[0];
                    }
                });
                needsPhotoRewatermark = true;
            }
            saveDraft();
        });
    });

    // Pastikan tombol Back browser HP (bfcache) tidak memakai idempotency_key lama yang sudah tersimpan
    function regenerateIdempotencyKey() {
        const keyInput = document.getElementById('idempotencyKey');
        if (!keyInput) return;
        if (window.crypto && typeof window.crypto.randomUUID === 'function') {
            keyInput.value = window.crypto.randomUUID();
        } else {
            keyInput.value = 'hamp-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
        }
    }
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            isSubmitting = false;
            setSubmitBusy(false);
            regenerateIdempotencyKey();
        }
    });

    // Pencarian & List Penerima Manfaat (Client-Side Instant)
    const searchInput = document.getElementById('penerimaSearchInput');
    const resultsWrap = document.getElementById('penerimaResultsList');

    function selectPenerima(item, keepExistingLokasi = false, autoAdvance = false) {
        const isSwitching = selectedPenerima && selectedPenerima.id !== item.id;
        selectedPenerima = item;
        document.getElementById('selectedPenerimaId').value = item.id;
        const displayName = (item.no_urut ? `#${item.no_urut} ` : '') + item.nama;
        const displayMeta = `ID: ${item.masked_id} | Status: ${item.status_label} | Progres: ${item.progress_percent}% (${item.progress_count}/${item.progress_total} tahap)`;
        document.getElementById('selectedPenerimaBox').style.display = 'block';
        document.getElementById('selectedPenerimaName').textContent = displayName;
        document.getElementById('selectedPenerimaMeta').textContent = displayMeta;

        const s3Name = document.getElementById('step3PenerimaName');
        const s3Meta = document.getElementById('step3PenerimaMeta');
        const s3AlreadyBanner = document.getElementById('step3AlreadyTodayBanner');
        const s3CompletedBanner = document.getElementById('step3CompletedBanner');
        if (s3Name) s3Name.textContent = displayName;
        if (s3Meta) s3Meta.textContent = displayMeta;
        if (s3AlreadyBanner) {
            s3AlreadyBanner.style.display = (item.has_today_session && !item.resume_url) ? 'block' : 'none';
        }
        if (s3CompletedBanner) {
            s3CompletedBanner.style.display = (item.status === 'selesai' || item.progress_percent >= 100) ? 'block' : 'none';
        }

        if (isSwitching && processedPhotos.length > 0) {
            needsPhotoRewatermark = true;
        }

        const resumeBox = document.getElementById('selectedPenerimaResumeBox');
        const resumeLink = document.getElementById('selectedPenerimaResumeLink');
        if (resumeBox && resumeLink) {
            if (item.resume_url) {
                resumeLink.href = item.resume_url;
                resumeBox.style.display = 'block';
            } else {
                resumeBox.style.display = 'none';
            }
        }

        const srLokasi = document.getElementById('srLokasiInput');
        if (!keepExistingLokasi || isSwitching) {
            srLokasi.value = item.lokasi_titik || '';
        }
        renderPenerimaList();
        updateWatermarkPreviewInfo();
        saveDraft();

        // 1-Ketuk pilih penerima langsung masuk layar foto jika penerima belum punya sesi berjalan hari ini
        if (autoAdvance && !item.resume_url) {
            goToStep(3);
        } else if (autoAdvance && item.resume_url) {
            document.getElementById('selectedPenerimaBox')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }

    function renderPenerimaList() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const filtered = PENERIMA_DATA.filter((item) => {
            if (statusFilter !== 'all' && item.status !== statusFilter) return false;
            if (!q) return true;
            return (
                item.nama.toLowerCase().includes(q) ||
                String(item.no_urut || '').includes(q) ||
                (item.lokasi_titik || '').toLowerCase().includes(q) ||
                (item.masked_id || '').toLowerCase().includes(q)
            );
        });

        resultsWrap.innerHTML = '';
        if (filtered.length === 0) {
            resultsWrap.innerHTML = '<div class="empty-state" style="padding:18px;">Tidak ada nama penerima yang cocok.</div>';
            return;
        }

        filtered.slice(0, 60).forEach((item) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'check-card' + (selectedPenerima && selectedPenerima.id === item.id ? ' is-selected' : '');
            btn.style.width = '100%';
            btn.style.textAlign = 'left';
            btn.style.justifyContent = 'space-between';

            const dateSessionBadgeText = WORK_DATE === TODAY_DATE
                ? 'Sudah ada laporan hari ini'
                : `Sudah ada laporan tgl ${WORK_DATE}`;
            btn.innerHTML = `
                <div style="min-width:0; flex:1;">
                    <div style="font-weight:700; font-size:15px;">${item.no_urut ? '#' + item.no_urut + ' ' : ''}${escapeHtml(item.nama)}</div>
                    <div class="muted" style="font-size:12px;">${escapeHtml(item.lokasi_titik || ('Desa ' + item.desa))} &middot; Progres <strong>${item.progress_percent}%</strong> (${item.progress_count}/${item.progress_total})</div>
                    ${item.has_today_session ? `<div style="margin-top:4px;"><span class="badge badge-progres" style="font-size:11px;">${escapeHtml(dateSessionBadgeText)}</span></div>` : ''}
                </div>
                <span class="badge badge-${item.status}" style="flex-shrink:0;">${escapeHtml(item.status_label)}</span>
            `;
            btn.addEventListener('click', () => selectPenerima(item, false, true));
            resultsWrap.appendChild(btn);
        });
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    searchInput?.addEventListener('input', renderPenerimaList);
    document.querySelectorAll('#penerimaStatusChips .chip').forEach((chip) => {
        chip.addEventListener('click', () => {
            statusFilter = chip.dataset.filter;
            document.querySelectorAll('#penerimaStatusChips .chip').forEach((c) => c.classList.remove('is-active'));
            chip.classList.add('is-active');
            renderPenerimaList();
        });
    });

    // Informasi Checklist Tahapan & Kunci Tahap Terakhir (Serah Terima butuh tahap 1-4 lengkap)
    const SR_PREREQ_STAGES = TAHAP_SR_OPTIONS.slice(0, -1);
    const SERAH_TERIMA_STAGE = 'Serah Terima';

    function getStageOptions() {
        return getJenis() === 'sr' ? TAHAP_SR_OPTIONS : TAHAP_PIPA_OPTIONS;
    }

    function getExistingCompletedStages() {
        return getJenis() === 'sr' && selectedPenerima ? (selectedPenerima.completed_tahap || []) : [];
    }

    function getBasketUniqueStages(excludeIndex = -1) {
        const options = getStageOptions();
        const fromPhotos = processedPhotos
            .filter((_, idx) => idx !== excludeIndex)
            .map((p) => p.stage)
            .filter(Boolean);
        return options.filter((opt) => fromPhotos.includes(opt));
    }

    function canSelectSerahTerima(excludeIndex = -1) {
        if (getJenis() !== 'sr') return true;
        const existing = getExistingCompletedStages();
        const basketOther = getBasketUniqueStages(excludeIndex);
        const combined = new Set([...existing, ...basketOther]);
        return SR_PREREQ_STAGES.every((stage) => combined.has(stage));
    }

    function pickNextDefaultStage() {
        const options = getStageOptions();
        const existing = getExistingCompletedStages();
        const basket = getBasketUniqueStages();
        const covered = new Set([...existing, ...basket]);

        if (getJenis() === 'sr') {
            // Pilih tahap 1-4 pertama yang belum ada
            const nextPrereq = SR_PREREQ_STAGES.find((s) => !covered.has(s));
            if (nextPrereq) return nextPrereq;
            // Semua tahap 1-4 sudah ada -> boleh otomatis ke Serah Terima bila belum ada
            if (!covered.has(SERAH_TERIMA_STAGE)) return SERAH_TERIMA_STAGE;
            return SR_PREREQ_STAGES[0];
        }

        return options.find((s) => !covered.has(s)) || options[0];
    }

    function updateStageChecklistCard() {
        const jenis = getJenis();
        const options = getStageOptions();
        const existing = getExistingCompletedStages();
        const basket = getBasketUniqueStages();
        const merged = options.filter((s) => existing.includes(s) || basket.includes(s));

        const titleEl = document.getElementById('stageChecklistTitle');
        const badgeEl = document.getElementById('stageChecklistBadge');
        const trackEl = document.getElementById('stageProgressTrack');
        const fillEl = document.getElementById('stageProgressFill');
        const gridEl = document.getElementById('stageChecklistGrid');
        const lockEl = document.getElementById('serahTerimaLockNote');

        if (jenis === 'sr' && selectedPenerima) {
            const pct = Math.round((merged.length / options.length) * 100);
            titleEl.textContent = `Dokumen SR: ${selectedPenerima.nama}`;
            badgeEl.textContent = `${pct}% (${merged.length}/${options.length})`;
            badgeEl.className = 'badge ' + (pct >= 100 ? 'badge-selesai' : 'badge-primary');
            trackEl.style.display = 'block';
            fillEl.style.width = `${pct}%`;
            fillEl.className = 'progress-fill' + (pct >= 100 ? ' is-success' : '');

            const unlocked = canSelectSerahTerima();
            lockEl.style.display = 'block';
            if (unlocked) {
                lockEl.style.background = 'var(--tertiary-container)';
                lockEl.style.color = 'var(--on-tertiary-container)';
                lockEl.textContent = 'Tahap 1–4 sudah lengkap. Tahap 5 (Serah Terima) sudah terbuka pada pilihan foto di bawah.';
            } else {
                const missing = SR_PREREQ_STAGES.filter((s) => !merged.includes(s));
                lockEl.style.background = 'var(--warning-container)';
                lockEl.style.color = 'var(--on-warning-container)';
                lockEl.textContent = `Tahap 5 (Serah Terima) terkunci sebelum dokumentasi tahap 1–4 lengkap. Belum ada: ${missing.join(', ')}.`;
            }
        } else {
            titleEl.textContent = 'Kelengkapan Dokumentasi Jalur Pipa';
            badgeEl.textContent = `${merged.length}/${options.length} tahap di laporan ini`;
            badgeEl.className = 'badge badge-primary';
            trackEl.style.display = 'none';
            lockEl.style.display = 'none';
        }

        gridEl.innerHTML = '';
        options.forEach((opt, i) => {
            const inDb = existing.includes(opt);
            const inBasket = basket.includes(opt);
            const isLocked = jenis === 'sr' && opt === SERAH_TERIMA_STAGE && !canSelectSerahTerima() && !inDb;

            let bg = 'var(--surface-container-low)';
            let fg = 'var(--on-surface-variant)';
            let icon = `${i + 1}.`;
            let sub = isLocked ? 'Terkunci' : 'Belum ada';

            if (inDb) {
                bg = 'var(--tertiary-container)';
                fg = 'var(--on-tertiary-container)';
                icon = '✓';
                sub = 'Tersimpan';
            } else if (inBasket) {
                bg = 'var(--primary-container)';
                fg = 'var(--on-primary-container)';
                icon = '✓';
                sub = 'Di foto ini';
            }

            const itemEl = document.createElement('div');
            itemEl.style.cssText = `display:flex; align-items:flex-start; gap:7px; padding:8px 10px; border-radius:10px; background:${bg}; color:${fg}; font-size:12px;`;
            itemEl.innerHTML = `
                <span style="font-weight:800; flex-shrink:0;">${icon}</span>
                <div style="min-width:0; line-height:1.25;">
                    <div style="font-weight:${(inDb || inBasket) ? '700' : '600'};">${escapeHtml(opt)}</div>
                    <div style="font-size:11px; opacity:0.85;">${sub}</div>
                </div>
            `;
            gridEl.appendChild(itemEl);
        });

        const doneHintEl = document.getElementById('allStagesDoneHint');
        if (doneHintEl) {
            doneHintEl.style.display = (merged.length >= options.length && processedPhotos.length > 0) ? 'block' : 'none';
        }
    }

    async function enforceSerahTerimaLock() {
        if (getJenis() !== 'sr') return;
        for (let i = 0; i < processedPhotos.length; i++) {
            if (processedPhotos[i].stage === SERAH_TERIMA_STAGE && !canSelectSerahTerima(i)) {
                const fallbackStage = pickNextDefaultStage();
                showError(`Tahap Serah Terima dikunci kembali karena dokumentasi tahap 1–4 belum lengkap. Foto #${i + 1} dipindahkan ke "${fallbackStage}".`);
                await rewatermarkPhotoAt(i, fallbackStage, true);
                break;
            }
        }
    }

    // GPS Geolocation + Reverse Geocoding Alamat Otomatis (Non-blocking)
    async function reverseGeocode(lat, lng) {
        const statusEl = document.getElementById('gpsStatusText');
        try {
            const resp = await fetch(`${GEOCODE_URL}?lat=${encodeURIComponent(lat)}&lng=${encodeURIComponent(lng)}`, {
                headers: { 'Accept': 'application/json' },
            });
            const data = await resp.json().catch(() => ({}));
            if (resp.ok && data.ok && data.address) {
                gpsAddress = data.address;
                const correctedNote = data.village_corrected
                    ? ` <span class="badge badge-selesai" style="font-size:11px; margin-left:4px;">Desa otomatis ke ${escapeHtml(DESA_DEFAULT)}</span>`
                    : '';
                statusEl.innerHTML = `<strong>GPS &amp; Alamat Aktif:</strong> ${escapeHtml(gpsAddress)} <span class="muted">(${lat.toFixed(5)}, ${lng.toFixed(5)})</span>${correctedNote}`;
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
                    // Bersihkan koordinat luar desa bila foto sempat diambil sebelum reverseGeocode selesai
                    if (processedPhotos.some((p) => p.hasGps)) {
                        updateWatermarkPreviewInfo();
                        updateConfirmationBox();
                        rewatermarkAllPhotos();
                        return;
                    }
                }
                updateWatermarkPreviewInfo();
                updateConfirmationBox();
                renderPhotoPreviews();
                return;
            }
        } catch (_) {}
        statusEl.innerHTML = `<strong>GPS Aktif:</strong> ${lat.toFixed(5)}, ${lng.toFixed(5)} <span class="muted">(alamat jalan otomatis tidak terjangkau, memakai lokasi teks)</span>`;
    }

    function fetchGps() {
        gpsFetchedOnce = true;
        const statusEl = document.getElementById('gpsStatusText');
        if (!navigator.geolocation) {
            statusEl.textContent = 'Perangkat tidak mendukung GPS. Watermark tetap menampilkan lokasi teks & waktu.';
            return;
        }
        statusEl.textContent = 'Mengambil koordinat GPS & nama jalan otomatis...';
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                gpsCoords.lat = pos.coords.latitude;
                gpsCoords.lng = pos.coords.longitude;
                document.getElementById('latInput').value = gpsCoords.lat.toFixed(7);
                document.getElementById('lngInput').value = gpsCoords.lng.toFixed(7);
                statusEl.innerHTML = `<strong>GPS Aktif:</strong> ${gpsCoords.lat.toFixed(5)}, ${gpsCoords.lng.toFixed(5)} &middot; Mencari nama jalan...`;
                reverseGeocode(gpsCoords.lat, gpsCoords.lng);
            },
            () => {
                statusEl.textContent = 'GPS belum diizinkan/aktif. Watermark tetap berjalan dengan lokasi teks & waktu.';
            },
            { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 }
        );
    }
    document.getElementById('retryGpsBtn')?.addEventListener('click', fetchGps);

    // Upload Foto: Antrean Sekuensial + Watermark
    const cameraInput = document.getElementById('cameraInput');
    const galleryInput = document.getElementById('galleryInput');
    document.getElementById('cameraBtn')?.addEventListener('click', () => cameraInput.click());
    document.getElementById('galleryBtn')?.addEventListener('click', () => galleryInput.click());

    function getCurrentLokasiText() {
        if (getJenis() === 'sr') {
            return (document.getElementById('srLokasiInput').value || '').trim();
        }
        return (document.getElementById('pipaLokasiInput').value || '').trim();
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

    function useGpsForWatermark() {
        const cb = document.getElementById('useGpsWatermarkCb');
        return cb ? cb.checked : true;
    }

    document.getElementById('useGpsWatermarkCb')?.addEventListener('change', () => {
        updateWatermarkPreviewInfo();
        updateConfirmationBox();
        if (processedPhotos.length > 0 && !isProcessingPhotos) {
            rewatermarkAllPhotos();
        } else {
            renderPhotoPreviews();
        }
    });

    function updateWatermarkPreviewInfo() {
        const el = document.getElementById('watermarkPreviewInfo');
        if (!el) return;
        const jenis = getJenis();
        const lok = getCurrentLokasiText();
        const useGps = useGpsForWatermark() && Boolean(gpsAddress);
        const fullLok = useGps
            ? dedupeAddress([lok, gpsAddress].filter(Boolean).join(', '))
            : dedupeAddress([lok, `Desa ${DESA_DEFAULT}`, `Kec. ${KEC_DEFAULT}`].filter(Boolean).join(', '));
        if (jenis === 'pipa' && !lok && !useGps) {
            el.innerHTML = `<strong>Tips Watermark Pipa:</strong> Isi kolom <em>Lokasi / Segmen Jalur Pipa</em> di atas atau aktifkan GPS sebelum memotret. Saat ini: <strong>${escapeHtml(fullLok)}</strong>.`;
        } else {
            el.innerHTML = `<strong>Alamat pada Watermark Foto:</strong> ${escapeHtml(fullLok)}`;
        }
    }

    function buildPhotoMeta(stageName) {
        const useGps = useGpsForWatermark();
        return {
            jenisPekerjaan: getJenis(),
            tahapPekerjaan: stageName || pickNextDefaultStage(),
            namaPenerima: selectedPenerima?.nama || '',
            lokasiTitik: getCurrentLokasiText(),
            gpsAddress: useGps ? (gpsAddress || '') : '',
            desaDefault: DESA_DEFAULT,
            kecamatanDefault: KEC_DEFAULT,
            latitude: useGps ? gpsCoords.lat : null,
            longitude: useGps ? gpsCoords.lng : null,
            tanggalKerja: document.getElementById('tanggalInput')?.value || '',
        };
    }

    function setSubmitBusy(busy) {
        isProcessingPhotos = busy;
        submitBtn.disabled = busy;
        if (submitContinueBtn) submitContinueBtn.disabled = busy;
    }

    async function syncPhotosAfterContextChange() {
        if (processedPhotos.length === 0) {
            needsPhotoRewatermark = false;
            return;
        }
        needsPhotoRewatermark = false;
        const allowed = getStageOptions();
        for (let i = 0; i < processedPhotos.length; i++) {
            const p = processedPhotos[i];
            if (!allowed.includes(p.stage)) {
                p.stage = pickNextDefaultStage();
            }
            if (getJenis() === 'sr' && p.stage === SERAH_TERIMA_STAGE && !canSelectSerahTerima(i)) {
                p.stage = pickNextDefaultStage();
            }
        }
        await rewatermarkAllPhotos();
        updateStageChecklistCard();
        updateConfirmationBox();
    }

    async function rewatermarkAllPhotos() {
        if (processedPhotos.length === 0) return;
        if (isProcessingPhotos) {
            pendingRewatermark = true;
            return;
        }
        pendingRewatermark = false;
        lokasiDirtyAfterPhoto = false;
        setSubmitBusy(true);
        const queueEl = document.getElementById('photoQueueStatus');
        queueEl.style.display = 'block';
        try {
            for (let i = 0; i < processedPhotos.length; i++) {
                const item = processedPhotos[i];
                queueEl.textContent = `Memperbarui watermark foto ${i + 1} dari ${processedPhotos.length}...`;
                const reprocessed = await window.HampPhotoEngine.processSinglePhoto(item.sourceFile, buildPhotoMeta(item.stage));
                URL.revokeObjectURL(item.previewUrl);
                item.file = reprocessed.file;
                item.previewUrl = reprocessed.previewUrl;
                item.sizeKb = reprocessed.sizeKb;
                item.hasGps = Boolean(useGpsForWatermark() && gpsCoords.lat && gpsCoords.lng);
            }
            renderPhotoPreviews();
        } catch (err) {
            showError(err?.message || 'Gagal memperbarui watermark foto.');
        } finally {
            queueEl.style.display = 'none';
            setSubmitBusy(false);
            if (pendingRewatermark && processedPhotos.length > 0) {
                pendingRewatermark = false;
                rewatermarkAllPhotos();
            }
        }
    }
    rewmAllBtn?.addEventListener('click', rewatermarkAllPhotos);

    async function handleFileSelection(files) {
        if (!files || files.length === 0) return;
        setSubmitBusy(true);
        const queueEl = document.getElementById('photoQueueStatus');
        queueEl.style.display = 'block';

        try {
            const rawFiles = Array.from(files);

            for (let i = 0; i < rawFiles.length; i++) {
                // Otomatis arahkan ke tahap berikutnya yang belum lengkap (menghormati kunci Serah Terima)
                const autoStage = pickNextDefaultStage();
                queueEl.textContent = `Mengompresi & memberi watermark foto ${i + 1} dari ${rawFiles.length} (${autoStage})...`;
                const processed = await window.HampPhotoEngine.processSinglePhoto(rawFiles[i], buildPhotoMeta(autoStage));
                processedPhotos.push({
                    sourceFile: rawFiles[i],
                    file: processed.file,
                    previewUrl: processed.previewUrl,
                    sizeKb: processed.sizeKb,
                    stage: autoStage,
                    hasGps: Boolean(useGpsForWatermark() && gpsCoords.lat && gpsCoords.lng),
                });
            }

            renderPhotoPreviews();
            updateStageChecklistCard();
            updateConfirmationBox();
        } catch (err) {
            showError(err?.message || 'Gagal memproses salah satu foto. Coba pilih ulang foto tersebut.');
        } finally {
            queueEl.style.display = 'none';
            setSubmitBusy(false);
            cameraInput.value = '';
            galleryInput.value = '';
        }
    }

    async function rewatermarkPhotoAt(index, newStage, skipLockRecheck = false) {
        const item = processedPhotos[index];
        if (!item) return;
        if (getJenis() === 'sr' && newStage === SERAH_TERIMA_STAGE && !canSelectSerahTerima(index)) {
            showError('Tahap Serah Terima belum dapat dipilih sebelum dokumentasi tahap 1–4 lengkap.');
            renderPhotoPreviews();
            return;
        }

        setSubmitBusy(true);
        const queueEl = document.getElementById('photoQueueStatus');
        queueEl.style.display = 'block';
        queueEl.textContent = `Memperbarui watermark foto #${index + 1} ke "${newStage}"...`;

        try {
            const reprocessed = await window.HampPhotoEngine.processSinglePhoto(item.sourceFile, buildPhotoMeta(newStage));
            URL.revokeObjectURL(item.previewUrl);
            item.file = reprocessed.file;
            item.previewUrl = reprocessed.previewUrl;
            item.sizeKb = reprocessed.sizeKb;
            item.stage = newStage;
            if (!skipLockRecheck) {
                await enforceSerahTerimaLock();
            }
            renderPhotoPreviews();
            updateStageChecklistCard();
            updateConfirmationBox();
        } catch (err) {
            showError(err?.message || 'Gagal memperbarui watermark foto.');
        } finally {
            queueEl.style.display = 'none';
            setSubmitBusy(false);
        }
    }

    cameraInput?.addEventListener('change', (e) => handleFileSelection(e.target.files));
    galleryInput?.addEventListener('change', (e) => handleFileSelection(e.target.files));

    function renderPhotoPreviews() {
        const grid = document.getElementById('photoPreviewGrid');
        const badge = document.getElementById('photoCountBadge');
        const warnBox = document.getElementById('srPhotoWarning');
        const goodBox = document.getElementById('srPhotoGood');
        const jenis = getJenis();

        const totalKb = processedPhotos.reduce((acc, p) => acc + p.sizeKb, 0);
        const sizeLabel = totalKb >= 1024 ? `${(totalKb / 1024).toFixed(1)} MB` : `${totalKb} KB`;
        badge.textContent = processedPhotos.length > 0 ? `${processedPhotos.length} foto (±${sizeLabel})` : '0 foto';
        badge.className = 'badge ' + (processedPhotos.length > 0 ? 'badge-primary' : 'badge-neutral');
        if (rewmAllBtn) {
            rewmAllBtn.style.display = processedPhotos.length > 0 ? 'inline-flex' : 'none';
            const missingGpsCount = (useGpsForWatermark() && gpsCoords.lat && gpsCoords.lng)
                ? processedPhotos.filter((p) => !p.hasGps).length
                : 0;
            if (missingGpsCount > 0) {
                rewmAllBtn.textContent = `Perbarui Watermark (${missingGpsCount} belum GPS)`;
                rewmAllBtn.className = 'btn btn-sm btn-primary';
            } else if (lokasiDirtyAfterPhoto) {
                rewmAllBtn.textContent = 'Perbarui Watermark (lokasi diubah)';
                rewmAllBtn.className = 'btn btn-sm btn-primary';
            } else {
                rewmAllBtn.textContent = 'Perbarui Watermark';
                rewmAllBtn.className = 'btn btn-sm btn-tonal';
            }
        }

        if (jenis === 'sr') {
            const existingPhotos = selectedPenerima ? (selectedPenerima.existing_photo_count || 0) : 0;
            const totalSrPhotos = existingPhotos + processedPhotos.length;
            const mergedStages = TAHAP_SR_OPTIONS.filter((s) =>
                getExistingCompletedStages().includes(s) || getBasketUniqueStages().includes(s)
            );
            const isCompleteSr = mergedStages.length >= TAHAP_SR_OPTIONS.length;

            if (!isCompleteSr && totalSrPhotos < 5) {
                warnBox.style.display = 'block';
                goodBox.style.display = 'none';
                document.getElementById('srPhotoWarningCount').textContent = String(totalSrPhotos);
            } else {
                warnBox.style.display = 'none';
                goodBox.style.display = 'block';
            }
        } else {
            warnBox.style.display = 'none';
            goodBox.style.display = 'none';
        }

        grid.innerHTML = '';
        const stageOptions = getStageOptions();
        processedPhotos.forEach((p, idx) => {
            const wrap = document.createElement('div');
            wrap.className = 'photo-stage-item';
            const serahTerimaAllowed = canSelectSerahTerima(idx);

            const optsHtml = stageOptions.map((opt, oi) => {
                const isLockedOpt = getJenis() === 'sr' && opt === SERAH_TERIMA_STAGE && !serahTerimaAllowed;
                const lockSuffix = isLockedOpt ? ' (Terkunci: lengkapi tahap 1-4)' : '';
                return `<option value="${escapeHtml(opt)}" ${opt === p.stage ? 'selected' : ''} ${isLockedOpt ? 'disabled' : ''}>${oi + 1}. ${escapeHtml(opt)}${lockSuffix}</option>`;
            }).join('');

            wrap.innerHTML = `
                <div class="photo-thumb-card">
                    <img src="${p.previewUrl}" alt="Foto ${idx + 1}" style="cursor:pointer;">
                    <span style="position:absolute; left:6px; bottom:6px; background:rgba(0,0,0,0.75); color:#fff; font-size:11px; font-weight:700; padding:2px 6px; border-radius:6px;">${p.sizeKb} KB</span>
                    <button type="button" class="photo-remove-btn" aria-label="Hapus foto ${idx + 1}">&times;</button>
                </div>
                <div class="photo-stage-footer">
                    <select class="photo-stage-select" aria-label="Tahap foto ${idx + 1}">${optsHtml}</select>
                </div>
            `;

            wrap.querySelector('img').addEventListener('click', () => {
                window.openPhotoLightbox(p.previewUrl, `Foto #${idx + 1} - ${p.stage} (${p.sizeKb} KB)`);
            });
            wrap.querySelector('.photo-remove-btn').addEventListener('click', async () => {
                URL.revokeObjectURL(p.previewUrl);
                processedPhotos.splice(idx, 1);
                await enforceSerahTerimaLock();
                renderPhotoPreviews();
                updateStageChecklistCard();
                updateConfirmationBox();
            });
            wrap.querySelector('.photo-stage-select').addEventListener('change', (e) => {
                rewatermarkPhotoAt(idx, e.target.value);
            });
            grid.appendChild(wrap);
        });
    }

    function updateConfirmationBox() {
        const { checked, unchecked } = getSelectedPetugas();
        const jenis = getJenis();
        const tgl = document.getElementById('tanggalInput').value;
        const lokasi = getCurrentLokasiText() || `Desa ${DESA_DEFAULT}, Kec. ${KEC_DEFAULT}`;
        const stages = getBasketUniqueStages();

        let html = `<div><strong>Tanggal:</strong> ${escapeHtml(tgl)}</div>`;
        html += `<div><strong>Pekerjaan:</strong> ${jenis === 'sr' ? 'Pemasangan SR' : 'Pemasangan Jalur Pipa'}</div>`;
        html += `<div><strong>Tahap Tercatat (${stages.length}):</strong> ${escapeHtml(stages.join(', ') || '-')}</div>`;
        if (jenis === 'sr' && selectedPenerima) {
            const existing = selectedPenerima.completed_tahap || [];
            const willFinish = existing.includes('Serah Terima') || stages.includes('Serah Terima');
            html += `<div><strong>Penerima:</strong> ${escapeHtml(selectedPenerima.nama)} (${willFinish ? 'Otomatis Selesai' : 'Otomatis Progres'})</div>`;
        }
        const displayLokasi = (useGpsForWatermark() && gpsAddress)
            ? dedupeAddress([getCurrentLokasiText(), gpsAddress].filter(Boolean).join(', '))
            : lokasi;
        html += `<div><strong>Lokasi:</strong> ${escapeHtml(displayLokasi)}</div>`;
        html += `<div style="margin-top:6px;"><strong>Hadir (${checked.length}):</strong> ${escapeHtml(checked.map(c => c.name).join(', '))}</div>`;
        if (unchecked.length > 0) {
            html += `<div style="margin-top:4px; color:#8a4b00;"><strong>Tidak Hadir (${unchecked.length}):</strong> ${escapeHtml(unchecked.map(u => u.name).join(', '))}</div>`;
        }
        document.getElementById('confirmSummaryBox').innerHTML = html;
    }

    function updateExpressBar() {
        const bar = document.getElementById('expressAttendanceBar');
        if (!bar) return;
        const showBar = currentStep > 1;
        bar.style.display = showBar ? 'block' : 'none';
        if (!showBar) return;

        const { checked } = getSelectedPetugas();
        const tglVal = document.getElementById('tanggalInput')?.value || TODAY_DATE;
        const jenis = getJenis();
        const isToday = tglVal === TODAY_DATE;
        const dateText = isToday ? 'Hari Ini' : `Tgl ${tglVal} (Susulan)`;
        const teamSummary = document.getElementById('expressTeamSummary');
        const teamNames = document.getElementById('expressTeamNames');
        const switchBtn = document.getElementById('expressSwitchJenisBtn');

        if (teamSummary) {
            teamSummary.textContent = `✓ Tim ${dateText}: ${checked.length} Petugas Hadir · ${jenis === 'sr' ? 'Pemasangan SR' : 'Jalur Pipa'}`;
        }
        if (teamNames) {
            const previewNames = checked.slice(0, 4).map((c) => c.name).join(', ');
            const extra = checked.length > 4 ? ` +${checked.length - 4} lainnya` : '';
            teamNames.textContent = previewNames ? (previewNames + extra) : 'Belum ada petugas dipilih';
        }
        if (switchBtn) {
            switchBtn.textContent = jenis === 'sr' ? 'Ganti ke Pipa' : 'Ganti ke SR';
        }
    }

    function setJenisMode(targetJenis) {
        const radio = document.querySelector(`input[name="jenis_pekerjaan"][value="${targetJenis}"]`);
        if (radio) {
            radio.checked = true;
            document.querySelectorAll('.jenis-card').forEach((c) => {
                c.classList.toggle('is-selected', c.querySelector('input').checked);
            });
            radio.dispatchEvent(new Event('change'));
        }
    }

    document.getElementById('expressEditTeamBtn')?.addEventListener('click', () => goToStep(1));
    document.getElementById('expressSwitchJenisBtn')?.addEventListener('click', () => {
        const nextJenis = getJenis() === 'sr' ? 'pipa' : 'sr';
        setJenisMode(nextJenis);
        goToStep(nextJenis === 'pipa' ? 3 : 2);
    });
    document.getElementById('changePenerimaBtn')?.addEventListener('click', () => goToStep(2));

    function goToStep(step) {
        showError('');
        currentStep = step;
        const jenis = getJenis();

        [step1, step2, step3].forEach((sec, idx) => {
            const isTarget = (idx + 1) === step;
            sec.style.display = isTarget ? 'block' : 'none';
            sec.classList.remove('step-animate-in');
            if (isTarget) {
                void sec.offsetWidth;
                sec.classList.add('step-animate-in');
            }
        });

        document.getElementById('pillStep1').style.background = 'var(--primary)';
        document.getElementById('pillStep2').style.background = step >= 2 ? 'var(--primary)' : 'var(--surface-container-highest)';
        document.getElementById('pillStep3').style.background = step >= 3 ? 'var(--primary)' : 'var(--surface-container-highest)';

        const subtitles = {
            1: 'Langkah 1: Pilih petugas yang hadir dan jenis pekerjaan',
            2: 'Langkah 2: Ketuk nama penerima manfaat SR untuk langsung foto',
            3: 'Langkah 3: Unggah foto dokumentasi ber-watermark & simpan',
        };
        document.getElementById('stepSubtitle').textContent = subtitles[step];

        const actionInner = document.getElementById('stickyActionInner');
        if (actionInner) {
            actionInner.classList.toggle('is-three-actions', step === 3);
        }
        prevBtn.style.display = step > 1 ? 'inline-flex' : 'none';
        prevBtn.innerHTML = step === 3 ? '&larr;' : 'Ubah Tim';
        nextBtn.style.display = step < 3 ? 'inline-flex' : 'none';
        if (submitContinueBtn) submitContinueBtn.style.display = step === 3 ? 'inline-flex' : 'none';
        submitBtn.style.display = step === 3 ? 'inline-flex' : 'none';

        const runWrap = document.getElementById('runningSessionsWrapper');
        if (runWrap) {
            runWrap.style.display = step === 3 ? 'none' : 'flex';
        }

        updateExpressBar();

        if (step === 2) {
            renderPenerimaList();
        }
        if (step === 3) {
            const srCard = document.getElementById('srStep3InfoCard');
            if (srCard) srCard.style.display = jenis === 'sr' ? 'block' : 'none';
            document.getElementById('pipaFieldsCard').style.display = jenis === 'pipa' ? 'block' : 'none';
            updateStageChecklistCard();
            if (!gpsFetchedOnce) {
                fetchGps();
            }
            updateWatermarkPreviewInfo();
            renderPhotoPreviews();
            updateConfirmationBox();
            if (needsPhotoRewatermark && processedPhotos.length > 0) {
                syncPhotosAfterContextChange();
            }
        }

        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    nextBtn.addEventListener('click', () => {
        const jenis = getJenis();
        if (currentStep === 1) {
            const { checked } = getSelectedPetugas();
            if (checked.length === 0) {
                showError('Pilih minimal 1 petugas yang hadir terlebih dahulu.');
                return;
            }
            if (jenis === 'pipa') {
                goToStep(3);
            } else if (selectedPenerima && !selectedPenerima.resume_url) {
                goToStep(3);
            } else {
                goToStep(2);
            }
        } else if (currentStep === 2) {
            if (!selectedPenerima) {
                showError('Pilih nama penerima manfaat untuk pemasangan SR terlebih dahulu.');
                return;
            }
            goToStep(3);
        }
    });

    prevBtn.addEventListener('click', () => {
        if (currentStep === 3 && getJenis() === 'pipa') {
            goToStep(1);
        } else {
            goToStep(Math.max(1, currentStep - 1));
        }
    });

    // Submit Asinkron dengan Progress Overlay + Retry saat Sinyal Putus
    async function submitAbsensi(targetSesi = 'selesai_hari_ini') {
        if (isSubmitting) return;
        if (isProcessingPhotos) {
            showError('Tunggu hingga proses kompresi & watermark foto selesai.');
            return;
        }
        if (processedPhotos.length === 0) {
            showError('Unggah minimal 1 foto dokumentasi pekerjaan terlebih dahulu.');
            return;
        }

        lastRequestedSesi = targetSesi;
        document.getElementById('statusSesiInput').value = targetSesi;
        isSubmitting = true;
        submitBtn.disabled = true;
        if (submitContinueBtn) submitContinueBtn.disabled = true;
        const manualLok = getCurrentLokasiText();
        const useGps = useGpsForWatermark() && Boolean(gpsAddress);
        document.getElementById('lokasiManualInput').value = dedupeAddress(manualLok);
        document.getElementById('lokasiTitikFinal').value = useGps
            ? dedupeAddress([manualLok, gpsAddress].filter(Boolean).join(', '))
            : dedupeAddress(manualLok);
        showError('');

        const overlay = document.getElementById('uploadOverlay');
        const titleEl = document.getElementById('uploadOverlayTitle');
        const descEl = document.getElementById('uploadOverlayDesc');
        const barEl = document.getElementById('uploadProgressBar');
        const errActions = document.getElementById('uploadErrorActions');

        overlay.style.display = 'flex';
        errActions.style.display = 'none';
        titleEl.textContent = targetSesi === 'berjalan' ? 'Menyimpan Sesi Berjalan...' : 'Mengirim Absensi & Foto...';
        descEl.textContent = `Mengunggah data beserta ${processedPhotos.length} foto terkompresi...`;
        barEl.style.width = '35%';

        const formData = new FormData(document.getElementById('absensiWizardForm'));
        // Jangan simpan koordinat GPS luar desa ke DB bila sakelar GPS watermark dilepas
        if (!useGpsForWatermark()) {
            formData.set('latitude', '');
            formData.set('longitude', '');
        }
        // Pastikan daftar petugas hadir selalu tersinkron eksplisit meski Langkah 1 disembunyikan (khususnya alur Jalur Pipa)
        formData.delete('petugas_ids[]');
        const { checked: selectedPetugas } = getSelectedPetugas();
        selectedPetugas.forEach((p) => {
            formData.append('petugas_ids[]', p.id);
        });
        processedPhotos.forEach((p) => {
            formData.append('photos[]', p.file, p.file.name);
            formData.append('photo_stages[]', p.stage || '');
        });

        try {
            const resp = await fetch(@json(route('petugas.absensi.store')), {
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
                const err = new Error(data?.message || 'Sesi PIN Anda telah berakhir atau PIN diubah Admin. Silakan masuk PIN kembali (draft form Anda tetap tersimpan).');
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
                throw new Error('Total ukuran foto terlalu besar untuk sekali kirim. Kurangi jumlah foto lalu lanjutkan sisanya lewat tombol Resume.');
            }
            if (!resp.ok || !data || data.ok !== true) {
                const firstErr = data?.errors ? Object.values(data.errors)[0][0] : (data?.message || 'Gagal menyimpan data. Periksa koneksi lalu coba lagi.');
                throw new Error(firstErr);
            }

            barEl.style.width = '100%';
            processedPhotos = [];
            localStorage.removeItem(DRAFT_KEY);
            window.location.href = data.redirect_url || @json(route('petugas.daftar'));
        } catch (err) {
            isSubmitting = false;
            submitBtn.disabled = false;
            if (submitContinueBtn) submitContinueBtn.disabled = false;
            titleEl.textContent = err?.kind === 'auth' ? 'Sesi PIN Berakhir' : 'Pengiriman Terganggu';
            descEl.textContent = (err?.message || 'Koneksi terputus.') + (err?.kind ? '' : ' Data dan foto Anda tetap aman di layar ini.');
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

    submitContinueBtn?.addEventListener('click', () => submitAbsensi('berjalan'));
    submitBtn.addEventListener('click', () => submitAbsensi('selesai_hari_ini'));
    document.getElementById('retryUploadBtn')?.addEventListener('click', () => submitAbsensi(lastRequestedSesi));
    document.getElementById('closeUploadOverlayBtn')?.addEventListener('click', () => {
        document.getElementById('uploadOverlay').style.display = 'none';
    });

    // Auto-Save Draft ke localStorage (expire 12 jam) agar tahan reload tab saat HP RAM kecil membuka kamera
    function saveDraft() {
        try {
            const { checked } = getSelectedPetugas();
            localStorage.setItem(DRAFT_KEY, JSON.stringify({
                savedAt: Date.now(),
                tanggal: document.getElementById('tanggalInput').value,
                petugasIds: checked.map((c) => c.id),
                petugasEdited: petugasEditedByUser,
                jenis: getJenis(),
                penerimaId: selectedPenerima?.id || null,
                srLokasi: document.getElementById('srLokasiInput').value,
                pipaLokasi: document.getElementById('pipaLokasiInput').value,
                panjangPipa: document.getElementById('panjangPipaInput').value,
                detail: document.getElementById('detailKegiatanInput').value,
            }));
        } catch (_) {}
    }

    function applyTeamForSelectedDate(dateVal) {
        const teamIds = RECENT_DATE_TEAMS && RECENT_DATE_TEAMS[dateVal];
        if (Array.isArray(teamIds) && teamIds.length > 0) {
            const idSet = new Set(teamIds.map(String));
            document.querySelectorAll('.petugas-checkbox').forEach((cb) => {
                cb.checked = idSet.has(String(cb.value));
            });
            updatePetugasSummary();
            return teamIds.length;
        }
        return 0;
    }

    function updateBackdateNotice(syncTeam = false) {
        const box = document.getElementById('backdateNoticeBox');
        const val = (document.getElementById('tanggalInput')?.value || '').trim();
        if (!box) return;
        const syncedCount = syncTeam ? applyTeamForSelectedDate(val) : 0;
        if (val && val < TODAY_DATE) {
            const parts = val.split('-');
            const displayDate = parts.length === 3 ? `${parts[2]}-${parts[1]}-${parts[0]}` : val;
            const teamNote = syncedCount > 0
                ? `Daftar hadir otomatis disamakan dengan laporan pada tanggal tersebut (${syncedCount} petugas). Ubah jika ada perbedaan.`
                : 'Belum ada laporan pada tanggal tersebut — periksa ulang centang petugas yang hadir hari itu agar HOK tercatat tepat.';
            box.innerHTML = `<strong>Mode Input Pekerjaan Susulan (Tgl ${escapeHtml(displayDate)}):</strong> ${teamNote}`;
            box.style.display = 'block';
        } else {
            box.style.display = 'none';
            box.textContent = '';
        }
    }

    ['tanggalInput', 'srLokasiInput', 'pipaLokasiInput', 'panjangPipaInput', 'detailKegiatanInput'].forEach((id) => {
        const el = document.getElementById(id);
        const handler = () => {
            if (id === 'tanggalInput') {
                const curVal = (el?.value || '').trim();
                if (curVal !== lastTanggalVal) {
                    lastTanggalVal = curVal;
                    updateBackdateNotice(true);
                    if (processedPhotos.length > 0) {
                        needsPhotoRewatermark = true;
                    }
                }
            } else if ((id === 'srLokasiInput' || id === 'pipaLokasiInput') && processedPhotos.length > 0) {
                lokasiDirtyAfterPhoto = true;
                renderPhotoPreviews();
            }
            updateWatermarkPreviewInfo();
            saveDraft();
        };
        el?.addEventListener('input', handler);
        if (id === 'tanggalInput') el?.addEventListener('change', handler);
    });

    // Aktifkan mode estafet multi-titik hanya saat dibuka dari redirect ?next=1 (tidak lengket di kunjungan normal)
    const continueNextCb = document.getElementById('continueNextCb');
    if (continueNextCb && IS_NEXT_RELAY) {
        continueNextCb.checked = true;
    }

    // Restore preselected penerima atau draft sebelumnya (jangan muat draft lama saat mode estafet ?next=1)
    if (PRESELECTED_ID) {
        const match = PENERIMA_DATA.find((p) => p.id === PRESELECTED_ID);
        if (match) selectPenerima(match);
    } else if (!IS_NEXT_RELAY) {
        try {
            const saved = JSON.parse(localStorage.getItem(DRAFT_KEY) || 'null');
            const isFresh = saved && saved.savedAt && (Date.now() - saved.savedAt) < (12 * 60 * 60 * 1000);
            if (isFresh) {
                if (saved.tanggal) document.getElementById('tanggalInput').value = saved.tanggal;
                const shouldRestoreTeam = !SMART_DEFAULT_TODAY
                    || Boolean(saved.petugasEdited)
                    || (saved.tanggal && saved.tanggal !== WORK_DATE);
                if (shouldRestoreTeam && Array.isArray(saved.petugasIds) && saved.petugasIds.length > 0) {
                    const idSet = new Set(saved.petugasIds.map(String));
                    document.querySelectorAll('.petugas-checkbox').forEach((cb) => {
                        cb.checked = idSet.has(String(cb.value));
                    });
                    petugasEditedByUser = Boolean(saved.petugasEdited);
                }
                if (saved.jenis === 'sr' || saved.jenis === 'pipa') {
                    const radio = document.querySelector(`input[name="jenis_pekerjaan"][value="${saved.jenis}"]`);
                    if (radio) {
                        radio.checked = true;
                        document.querySelectorAll('.jenis-card').forEach((c) => {
                            c.classList.toggle('is-selected', c.querySelector('input').checked);
                        });
                    }
                }
                if (saved.detail) document.getElementById('detailKegiatanInput').value = saved.detail;
                if (saved.pipaLokasi) document.getElementById('pipaLokasiInput').value = saved.pipaLokasi;
                if (saved.panjangPipa) document.getElementById('panjangPipaInput').value = saved.panjangPipa;
                if (saved.penerimaId) {
                    const m = PENERIMA_DATA.find((p) => p.id === saved.penerimaId);
                    if (m) selectPenerima(m, true);
                }
                if (saved.srLokasi) document.getElementById('srLokasiInput').value = saved.srLokasi;
            } else if (saved) {
                localStorage.removeItem(DRAFT_KEY);
            }
        } catch (_) {}
    }

    window.addEventListener('beforeunload', (e) => {
        if (processedPhotos.length > 0 && !isSubmitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    lastTanggalVal = (document.getElementById('tanggalInput')?.value || WORK_DATE).trim();
    updateBackdateNotice(false);
    updatePetugasSummary();

    // Express Same-Day / Relay Flow: jika absensi pada tanggal kerja sudah tercatat, langsung lewati Langkah 1!
    const currentTgl = document.getElementById('tanggalInput')?.value || TODAY_DATE;
    const { checked: initialChecked } = getSelectedPetugas();
    if (SMART_DEFAULT_TODAY && currentTgl === WORK_DATE && initialChecked.length > 0) {
        if (PRESELECTED_ID && selectedPenerima && !selectedPenerima.resume_url) {
            goToStep(3);
        } else if (getJenis() === 'pipa' && !PRESELECTED_ID) {
            goToStep(3);
        } else {
            goToStep(2);
        }
    }
})();
</script>
@endpush
