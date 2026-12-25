@extends('layouts.admin')

@section('title', 'Pengaturan Proyek & PIN - Admin HAMP 2026')

@section('content')
<div class="stack">
    <div>
        <h1 class="page-title">Pengaturan Proyek, Tarif HOK &amp; PIN</h1>
        <p class="page-subtitle">Atur target realisasi, upah harian (HOK), dan PIN 4 digit untuk akses petugas lapangan.</p>
    </div>

    {{-- Kartu Pengaturan PIN 4 Digit Petugas --}}
    <section class="card" style="border-color:var(--primary);">
        <h2 class="section-title">PIN 4 Digit Petugas Lapangan</h2>
        <div class="card-tonal" style="margin-bottom:14px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <div>
                <div class="stat-label">PIN Aktif Saat Ini (Versi #{{ $setting->pin_version }})</div>
                <div style="font-size:1.6rem; font-weight:800; letter-spacing:0.25em; margin-top:2px;" id="pinDisplay" data-pin="{{ $currentPin }}">
                    &bull;&bull;&bull;&bull;
                </div>
                <div class="muted" style="font-size:12px;">
                    Terakhir diubah: {{ $setting->pin_updated_at?->translatedFormat('d M Y H:i') ?? '-' }}
                </div>
            </div>
            <button type="button" id="togglePinView" class="btn btn-outlined btn-sm">Tampilkan PIN</button>
        </div>

        <form method="POST" action="{{ route('admin.pengaturan.pin') }}">
            @csrf
            <div class="form-group">
                <label class="form-label" for="petugas_pin">Ganti PIN Baru (4 Angka)</label>
                <input id="petugas_pin" type="text" name="petugas_pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" class="form-control" placeholder="Contoh: 4829" required>
                <div class="form-help">Saat PIN diubah, seluruh HP petugas yang sedang masuk dengan PIN lama akan otomatis keluar dan diminta memasukkan PIN baru.</div>
            </div>
            <button type="submit" class="btn btn-primary">Simpan PIN Baru</button>
        </form>
    </section>

    {{-- Kartu Pengaturan Proyek & Tarif HOK Default --}}
    <section class="card">
        <h2 class="section-title">Target Proyek &amp; Upah HOK Default</h2>
        <form method="POST" action="{{ route('admin.pengaturan.update') }}">
            @csrf
            @method('PUT')

            <div class="form-group">
                <label class="form-label" for="nama_proyek">Nama Proyek</label>
                <input id="nama_proyek" type="text" name="nama_proyek" class="form-control" value="{{ old('nama_proyek', $setting->nama_proyek) }}" required>
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="desa_default">Desa / Kelurahan Default</label>
                    <input id="desa_default" type="text" name="desa_default" class="form-control" value="{{ old('desa_default', $setting->desa_default) }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="kecamatan_default">Kecamatan Default</label>
                    <input id="kecamatan_default" type="text" name="kecamatan_default" class="form-control" value="{{ old('kecamatan_default', $setting->kecamatan_default) }}" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="target_sr">Target Jumlah SR (Opsional)</label>
                    <input id="target_sr" type="number" name="target_sr" inputmode="numeric" min="1" class="form-control" value="{{ old('target_sr', $setting->target_sr) }}" placeholder="Kosong = otomatis {{ $totalPenerimaAktif }} penerima aktif">
                </div>
                <div class="form-group">
                    <label class="form-label" for="target_pipa_meter">Target Panjang Pipa (Meter, Opsional)</label>
                    <input id="target_pipa_meter" type="number" name="target_pipa_meter" inputmode="decimal" step="any" min="0" class="form-control" value="{{ old('target_pipa_meter', $setting->target_pipa_meter) }}">
                </div>
                <div class="form-group">
                    <label class="form-label" for="tanggal_mulai">Tanggal Mulai Proyek</label>
                    <input id="tanggal_mulai" type="date" name="tanggal_mulai" class="form-control" value="{{ old('tanggal_mulai', $setting->tanggal_mulai?->toDateString()) }}">
                    @error('tanggal_mulai')
                        <div style="color:var(--error); font-size:12px; margin-top:4px;">{{ $message }}</div>
                    @enderror
                </div>
                <div class="form-group">
                    <label class="form-label" for="target_selesai">Target Selesai Proyek</label>
                    <input id="target_selesai" type="date" name="target_selesai" class="form-control" value="{{ old('target_selesai', $setting->target_selesai?->toDateString()) }}">
                    @error('target_selesai')
                        <div style="color:var(--error); font-size:12px; margin-top:4px;">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="default_upah_hok">Tarif Upah HOK Default (Rp / Hari)</label>
                <input id="default_upah_hok" type="number" name="default_upah_hok" inputmode="numeric" min="0" step="1" class="form-control" value="{{ old('default_upah_hok', $setting->default_upah_hok) }}" required>
                <div class="form-help">Digunakan bagi seluruh petugas yang tidak memiliki tarif HOK khusus.</div>
            </div>

            <div class="form-group">
                <label class="form-label" for="hok_mode">Aturan Hitung HOK Jika Pekerja Ikut SR &amp; Jalur Pipa di Tanggal Sama</label>
                <select id="hok_mode" name="hok_mode" class="form-select">
                    <option value="per_hari" @selected(old('hok_mode', $setting->effectiveHokMode()) === 'per_hari')>
                        1 Hari = 1 HOK (Gabungan SR &amp; Jalur Pipa di tanggal sama tetap 1 HOK — Standar Padat Karya)
                    </option>
                    <option value="per_jenis_per_hari" @selected(old('hok_mode', $setting->effectiveHokMode()) === 'per_jenis_per_hari')>
                        Terpisah per Jenis Pekerjaan (SR &amp; Jalur Pipa di tanggal sama dihitung masing-masing 1 HOK)
                    </option>
                </select>
                <div class="form-help">Catatan: Untuk pekerjaan Jalur Pipa (galian pipa) pada tanggal tersendiri, HOK selalu terhitung penuh di kedua mode.</div>
            </div>

            {{-- Dana Program HAMP & Kalkulator HOK Otomatis --}}
            <div class="card-tonal" style="border:1px solid #bfd3f2; margin-bottom:16px;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
                    <div>
                        <div style="font-weight:800; font-size:15px; color:var(--primary);">Dana Program HAMP &amp; Kalkulator HOK Otomatis</div>
                        <div class="muted" style="font-size:12px;">Hanya tampil di Panel Admin &amp; PDF LPJ Admin (tidak terlihat publik / petugas).</div>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="dana_program_hamp">Total Dana Program HAMP (Rp)</label>
                        <input id="dana_program_hamp" type="number" name="dana_program_hamp" inputmode="numeric" min="0" step="1" class="form-control" style="background:#ffffff;" value="{{ old('dana_program_hamp', $setting->dana_program_hamp) }}" placeholder="Contoh: 250000000">
                        @error('dana_program_hamp')
                            <div style="color:var(--error); font-size:12px; margin-top:4px;">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="persen_alokasi_hok">Porsi Alokasi HOK (%)</label>
                        <input id="persen_alokasi_hok" type="number" name="persen_alokasi_hok" inputmode="decimal" min="0" max="100" step="0.5" class="form-control" style="background:#ffffff;" value="{{ old('persen_alokasi_hok', $setting->persen_alokasi_hok ?? 25) }}">
                        <div class="chip-row" style="margin-top:6px;">
                            <button type="button" class="chip hok-pct-chip" data-pct="20">20%</button>
                            <button type="button" class="chip hok-pct-chip" data-pct="25">25%</button>
                            <button type="button" class="chip hok-pct-chip" data-pct="30">30%</button>
                            <button type="button" class="chip hok-pct-chip" data-pct="35">35%</button>
                        </div>
                        @error('persen_alokasi_hok')
                            <div style="color:var(--error); font-size:12px; margin-top:4px;">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="pagu_dana_hok_manual">Pagu Dana HOK Manual Sesuai RAB (Rp, Opsional)</label>
                    <input id="pagu_dana_hok_manual" type="number" name="pagu_dana_hok_manual" inputmode="numeric" min="0" step="1" class="form-control" style="background:#ffffff;" value="{{ old('pagu_dana_hok_manual', $setting->pagu_dana_hok_manual) }}" placeholder="Kosongkan untuk hitung otomatis dari Dana Program x % HOK">
                    @error('pagu_dana_hok_manual')
                        <div style="color:var(--error); font-size:12px; margin-top:4px;">{{ $message }}</div>
                    @enderror
                </div>

                {{-- Panel Hasil Hitung Otomatis (Live Preview) --}}
                <div id="hokAutoResultBox" class="card" style="background:#ffffff; padding:12px; margin-bottom:10px;">
                    <div style="font-size:12px; font-weight:700; color:var(--primary); margin-bottom:8px;">HASIL KALKULASI HOK OTOMATIS</div>
                    <div class="grid-stats" style="grid-template-columns: repeat(2, minmax(0, 1fr)); gap:8px;">
                        <div class="card-tonal" style="padding:10px;">
                            <div class="stat-label">Pagu Dana HOK</div>
                            <div id="calcPaguHok" style="font-size:1.05rem; font-weight:800; color:var(--primary);">
                                {{ $hokBudget['is_configured'] ? 'Rp ' . number_format($hokBudget['pagu_dana_hok'], 0, ',', '.') : '-' }}
                            </div>
                            <div id="calcNonHok" class="muted" style="font-size:11px;">
                                {{ $hokBudget['alokasi_non_hok'] !== null ? 'Material/BOP: Rp ' . number_format($hokBudget['alokasi_non_hok'], 0, ',', '.') : 'Isi Dana HAMP di atas' }}
                            </div>
                        </div>
                        <div class="card-tonal" style="padding:10px;">
                            <div class="stat-label">Kuota HOK Otomatis</div>
                            <div id="calcKuotaRealistis" style="font-size:1.05rem; font-weight:800; color:var(--tertiary);">
                                {{ $hokBudget['kuota_hok_realistis'] !== null ? number_format($hokBudget['kuota_hok_realistis'], 0, ',', '.') . ' HOK' : '-' }}
                            </div>
                            <div id="calcKuotaStandar" class="muted" style="font-size:11px;">
                                {{ $hokBudget['kuota_hok_standar'] !== null ? 'Standar default: ' . number_format($hokBudget['kuota_hok_standar'], 0, ',', '.') . ' HOK' : 'Memperhitungkan tarif khusus tim' }}
                            </div>
                        </div>
                        <div class="card-tonal" style="padding:10px;">
                            <div class="stat-label">Kapasitas Hari Tim Penuh</div>
                            <div id="calcHariTim" style="font-size:1rem; font-weight:800;">
                                {{ $hokBudget['estimasi_hari_tim_penuh'] !== null ? $hokBudget['estimasi_hari_tim_penuh'] . ' Hari Kerja' : '-' }}
                            </div>
                            <div class="muted" style="font-size:11px;">
                                Tim aktif: {{ $hokBudget['jumlah_petugas_aktif'] }} org (rata-rata Rp {{ number_format($hokBudget['rata_tarif_tim'], 0, ',', '.') }}/HOK)
                            </div>
                        </div>
                        <div class="card-tonal" style="padding:10px;">
                            <div class="stat-label">Alokasi per Titik SR</div>
                            <div id="calcPerSr" style="font-size:1rem; font-weight:800;">
                                {{ $hokBudget['hok_per_sr'] !== null ? $hokBudget['hok_per_sr'] . ' HOK / SR' : '-' }}
                            </div>
                            <div id="calcBiayaSr" class="muted" style="font-size:11px;">
                                {{ $hokBudget['biaya_hok_per_sr'] !== null ? 'Rp ' . number_format($hokBudget['biaya_hok_per_sr'], 0, ',', '.') . ' / SR (target ' . $hokBudget['target_sr'] . ' SR)' : 'Target ' . $hokBudget['target_sr'] . ' SR' }}
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Simulasi Rekomendasi Tarif HOK dari Target Jumlah HOK --}}
                <details style="font-size:13px;">
                    <summary style="cursor:pointer; font-weight:700; color:var(--primary);">Simulasi: Hitung Rekomendasi Tarif HOK dari Target HOK</summary>
                    <div style="margin-top:10px; display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end;">
                        <div style="flex:1; min-width:160px;">
                            <label class="form-label" for="simTargetHok" style="font-size:12px;">Target Total HOK (Hari-Orang)</label>
                            <input id="simTargetHok" type="number" inputmode="numeric" min="1" class="form-control" style="background:#ffffff;" placeholder="Contoh: 500">
                        </div>
                        <div style="flex:1; min-width:170px;">
                            <div class="muted" style="font-size:11px;">Rekomendasi Tarif HOK/Hari:</div>
                            <div id="simRekomendasiTarif" style="font-weight:800; font-size:15px; color:var(--tertiary);">-</div>
                        </div>
                        <button type="button" id="applyRekomendasiTarifBtn" class="btn btn-tonal btn-sm" disabled>Terapkan ke Tarif Default</button>
                    </div>
                </details>
            </div>

            {{-- Checkbox Ubah HOK Default Historis --}}
            <div class="card" style="background:var(--warning-container); border-color:#f4c48b; margin-bottom:16px;">
                <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer;">
                    <input type="checkbox" id="updateHistDefault" name="update_historical_default_hok" value="1" style="width:22px; height:22px; margin-top:2px; accent-color:var(--primary);">
                    <div>
                        <div style="font-weight:700; font-size:14px; color:var(--on-warning-container);">
                            Terapkan tarif default baru ke catatan HOK sebelumnya
                        </div>
                        <div style="font-size:12px; color:var(--on-warning-container); opacity:0.9;">
                            Hanya memperbarui catatan petugas yang memakai tarif default (tarif khusus Kepala Tukang/Tukang tetap aman).
                        </div>
                    </div>
                </label>
                <div id="histDefaultDateWrap" style="display:none; margin-top:10px;">
                    <label class="form-label" style="font-size:13px; color:var(--on-warning-container);">Mulai dari tanggal (opsional, kosong = semua catatan sebelumnya)</label>
                    <input type="date" name="historical_start_date" class="form-control" style="background:#ffffff;">
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-full">Simpan Pengaturan Proyek</button>
        </form>
    </section>

    {{-- Kartu Ganti Kata Sandi Admin --}}
    <section class="card">
        <h2 class="section-title">Keamanan Akun Admin ({{ auth()->user()?->email }})</h2>
        <form method="POST" action="{{ route('admin.pengaturan.password') }}">
            @csrf
            <div class="form-group">
                <label class="form-label" for="current_password">Kata Sandi Saat Ini</label>
                <input id="current_password" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
            </div>
            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="new_password">Kata Sandi Baru (Min. 8 Karakter)</label>
                    <input id="new_password" type="password" name="new_password" class="form-control" autocomplete="new-password" minlength="8" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="new_password_confirmation">Ulangi Kata Sandi Baru</label>
                    <input id="new_password_confirmation" type="password" name="new_password_confirmation" class="form-control" autocomplete="new-password" minlength="8" required>
                </div>
            </div>
            <button type="submit" class="btn btn-outlined">Perbarui Kata Sandi Admin</button>
        </form>
    </section>

    {{-- Zona Berbahaya: Reset Seluruh Pekerjaan --}}
    {{-- Kartu Perbaikan Nama Desa GPS & Watermark Foto Lama --}}
    <section class="card" style="border-color:#93c5fd;">
        <h2 class="section-title" style="color:var(--primary);">Perbaikan Nama Desa GPS &amp; Watermark Foto Lama</h2>
        <p style="font-size:13px; margin:0 0 12px; color:var(--on-surface);">
            Jika sebelumnya GPS sempat salah mendeteksi desa tetangga (<strong>Marga Mulya</strong>) padahal lokasi proyek berada di <strong>Desa {{ $setting->desa_default }}</strong>,
            alat ini membersihkan alamat di database sekaligus menggambar ulang panel watermark pada foto yang sudah terlanjur diupload (foto asli sebelumnya otomatis di-backup di server).
        </p>

        <div class="grid-stats" style="margin-bottom:14px;">
            <div class="card-tonal">
                <div class="stat-label">Log "Marga Mulya"</div>
                <div style="font-size:1.25rem; font-weight:800;">{{ $watermarkInspect['absensi_marga_mulya'] ?? 0 }}</div>
                <div class="muted" style="font-size:11px;">Catatan absensi</div>
            </div>
            <div class="card-tonal">
                <div class="stat-label">Penerima "Marga Mulya"</div>
                <div style="font-size:1.25rem; font-weight:800;">{{ $watermarkInspect['penerima_marga_mulya'] ?? 0 }}</div>
                <div class="muted" style="font-size:11px;">Data penerima SR</div>
            </div>
            <div class="card-tonal">
                <div class="stat-label">Foto Terdampak / GPS</div>
                <div style="font-size:1.25rem; font-weight:800; color:var(--primary);">{{ $watermarkInspect['photos_affected'] ?? 0 }}</div>
                <div class="muted" style="font-size:11px;">Dari {{ $watermarkInspect['photos_total'] ?? 0 }} total foto</div>
            </div>
            <div class="card-tonal">
                <div class="stat-label">Foto Tahap SR Gabungan</div>
                <div style="font-size:1.25rem; font-weight:800; color:var(--secondary);">{{ $watermarkInspect['photos_merged_sr'] ?? 0 }}</div>
                <div class="muted" style="font-size:11px;">Penggalian &amp; pemasangan SR</div>
            </div>
        </div>

        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <form method="POST" action="{{ route('admin.pengaturan.repair-watermarks') }}" onsubmit="return confirm('Bersihkan Marga Mulya di database dan perbaiki watermark pada foto terdampak/ber-GPS? Backup foto asli akan dibuat otomatis.')" style="margin:0;">
                @csrf
                <input type="hidden" name="scope" value="affected">
                <button type="submit" class="btn btn-primary btn-sm">Perbaiki Data &amp; Foto GPS ({{ $watermarkInspect['photos_affected'] ?? 0 }})</button>
            </form>
            <form method="POST" action="{{ route('admin.pengaturan.repair-watermarks') }}" onsubmit="return confirm('Perbarui watermark pada {{ $watermarkInspect['photos_merged_sr'] ?? 0 }} foto tahap gabungan (Penggalian dan pemasangan SR)? Backup foto asli dibuat otomatis.')" style="margin:0;">
                @csrf
                <input type="hidden" name="scope" value="merged-sr">
                <button type="submit" class="btn btn-tonal btn-sm">Sesuaikan Watermark Tahap SR Baru ({{ $watermarkInspect['photos_merged_sr'] ?? 0 }})</button>
            </form>
            <form method="POST" action="{{ route('admin.pengaturan.repair-watermarks') }}" onsubmit="return confirm('Terapkan ulang watermark bersih (Desa {{ $setting->desa_default }}) ke SELURUH {{ $watermarkInspect['photos_total'] ?? 0 }} foto lama? Backup foto asli akan dibuat otomatis.')" style="margin:0;">
                @csrf
                <input type="hidden" name="scope" value="all">
                <button type="submit" class="btn btn-outlined btn-sm">Perbarui Semua Foto ({{ $watermarkInspect['photos_total'] ?? 0 }})</button>
            </form>
        </div>
        <p class="form-help" style="margin-top:8px;">
            Untuk jumlah foto sangat banyak (ratusan foto), Admin juga dapat menjalankan perintah CLI di VPS: <code>php artisan hamp:repair-watermarks --scope=merged-sr</code> atau <code>--scope=all</code>.
        </p>
    </section>

    <section class="card" style="border-color:var(--error); background:#fff8f8;">
        <h2 class="section-title" style="color:var(--error);">Zona Berbahaya: Reset Seluruh Pekerjaan</h2>
        <p style="font-size:14px; margin:0 0 12px; color:var(--on-surface);">
            Aksi ini akan <strong>menghapus permanen seluruh catatan absensi, rekap HOK, dan file foto dokumentasi</strong>, serta mengembalikan status seluruh penerima manfaat ke <strong>Belum (0%)</strong>.
            Akun Admin, Pengaturan/PIN, Daftar Petugas, dan Daftar Penerima Manfaat tetap dipertahankan.
        </p>

        <form method="POST" action="{{ route('admin.pengaturan.reset-pekerjaan') }}" onsubmit="return confirm('PERINGATAN: Seluruh catatan pekerjaan dan foto akan dihapus permanen. Lanjutkan?')">
            @csrf
            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="reset_password">Kata Sandi Admin Saat Ini</label>
                    <input id="reset_password" type="password" name="current_password" class="form-control" autocomplete="current-password" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="reset_confirm_text">Ketik <code>RESET</code> untuk Konfirmasi</label>
                    <input id="reset_confirm_text" type="text" name="confirm_text" class="form-control" placeholder="Ketik RESET (huruf besar)" pattern="RESET" required>
                </div>
            </div>
            <button type="submit" class="btn btn-danger">Reset Seluruh Pekerjaan Sekarang</button>
        </form>
    </section>
</div>
@endsection

@push('scripts')
<script>
const pinDisp = document.getElementById('pinDisplay');
const toggleBtn = document.getElementById('togglePinView');
let shown = false;
toggleBtn?.addEventListener('click', () => {
    shown = !shown;
    pinDisp.textContent = shown ? pinDisp.dataset.pin : '\u2022\u2022\u2022\u2022';
    toggleBtn.textContent = shown ? 'Sembunyikan' : 'Tampilkan PIN';
});

const cbHist = document.getElementById('updateHistDefault');
const dateWrap = document.getElementById('histDefaultDateWrap');
cbHist?.addEventListener('change', () => {
    dateWrap.style.display = cbHist.checked ? 'block' : 'none';
});

// Live Kalkulator HOK Otomatis dari Dana Program HAMP
(function () {
    const danaInput = document.getElementById('dana_program_hamp');
    const pctInput = document.getElementById('persen_alokasi_hok');
    const manualInput = document.getElementById('pagu_dana_hok_manual');
    const tarifInput = document.getElementById('default_upah_hok');
    const targetSrInput = document.getElementById('target_sr');
    const simTargetHok = document.getElementById('simTargetHok');
    const simResultEl = document.getElementById('simRekomendasiTarif');
    const applyBtn = document.getElementById('applyRekomendasiTarifBtn');

    const TEAM_COUNT = {{ (int) $hokBudget['jumlah_petugas_aktif'] }};
    const TEAM_AVG_DIFF = {{ (int) ($hokBudget['rata_tarif_tim'] - $hokBudget['tarif_default']) }};
    const DEFAULT_TARGET_SR = {{ (int) $hokBudget['target_sr'] }};
    let latestRecTarif = 0;

    function fmtRp(n) {
        return 'Rp ' + Math.round(n).toLocaleString('id-ID');
    }

    function computePagu() {
        const dana = Math.max(0, Number(danaInput?.value || 0));
        const pct = Math.max(0, Math.min(100, Number(pctInput?.value || 0)));
        const manual = Math.max(0, Number(manualInput?.value || 0));
        const pagu = manual > 0 ? manual : (dana > 0 ? Math.round(dana * pct / 100) : 0);
        return { dana, pct, manual, pagu };
    }

    function recalc() {
        const { dana, pagu } = computePagu();
        const tarifDef = Math.max(0, Number(tarifInput?.value || 0));
        const avgTarif = TEAM_COUNT > 0 ? Math.max(1, tarifDef + TEAM_AVG_DIFF) : tarifDef;
        const dailyTeamCost = TEAM_COUNT > 0 ? avgTarif * TEAM_COUNT : 0;
        const targetSr = Math.max(1, Number(targetSrInput?.value || DEFAULT_TARGET_SR));

        const elPagu = document.getElementById('calcPaguHok');
        const elNonHok = document.getElementById('calcNonHok');
        const elKuotaReal = document.getElementById('calcKuotaRealistis');
        const elKuotaStd = document.getElementById('calcKuotaStandar');
        const elHariTim = document.getElementById('calcHariTim');
        const elPerSr = document.getElementById('calcPerSr');
        const elBiayaSr = document.getElementById('calcBiayaSr');

        if (pagu <= 0) {
            elPagu.textContent = '-';
            elNonHok.textContent = 'Isi Dana HAMP atau Pagu Manual di atas';
            elKuotaReal.textContent = '-';
            elKuotaStd.textContent = 'Memperhitungkan tarif khusus tim';
            elHariTim.textContent = '-';
            elPerSr.textContent = '-';
            elBiayaSr.textContent = 'Target ' + targetSr + ' SR';
        } else {
            elPagu.textContent = fmtRp(pagu);
            elNonHok.textContent = dana > 0 ? ('Material/BOP: ' + fmtRp(Math.max(0, dana - pagu))) : 'Mode pagu manual';
            const kStd = tarifDef > 0 ? Math.floor(pagu / tarifDef) : 0;
            const kReal = avgTarif > 0 ? Math.floor(pagu / avgTarif) : 0;
            const hariTim = dailyTeamCost > 0 ? Math.floor(pagu / dailyTeamCost) : 0;
            elKuotaReal.textContent = kReal.toLocaleString('id-ID') + ' HOK';
            elKuotaStd.textContent = 'Standar default: ' + kStd.toLocaleString('id-ID') + ' HOK';
            elHariTim.textContent = dailyTeamCost > 0 ? (hariTim.toLocaleString('id-ID') + ' Hari Kerja') : '-';
            elPerSr.textContent = (kReal / targetSr).toFixed(1) + ' HOK / SR';
            elBiayaSr.textContent = fmtRp(pagu / targetSr) + ' / SR (target ' + targetSr + ' SR)';
        }

        const simHok = Math.max(0, Number(simTargetHok?.value || 0));
        if (pagu > 0 && simHok > 0) {
            latestRecTarif = Math.floor((pagu / simHok) / 1000) * 1000;
            simResultEl.textContent = latestRecTarif > 0 ? (fmtRp(latestRecTarif) + ' / HOK') : fmtRp(Math.floor(pagu / simHok));
            applyBtn.disabled = latestRecTarif <= 0;
        } else {
            latestRecTarif = 0;
            simResultEl.textContent = '-';
            applyBtn.disabled = true;
        }
    }

    document.querySelectorAll('.hok-pct-chip').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (pctInput) pctInput.value = btn.dataset.pct;
            if (manualInput) manualInput.value = '';
            recalc();
        });
    });

    applyBtn?.addEventListener('click', () => {
        if (latestRecTarif > 0 && tarifInput) {
            tarifInput.value = String(latestRecTarif);
            recalc();
        }
    });

    [danaInput, pctInput, manualInput, tarifInput, targetSrInput, simTargetHok].forEach((el) => {
        el?.addEventListener('input', recalc);
    });
    recalc();
})();
</script>
@endpush
