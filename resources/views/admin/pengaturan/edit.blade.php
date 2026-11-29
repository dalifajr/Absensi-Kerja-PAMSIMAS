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
</script>
@endpush
