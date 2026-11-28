@extends('layouts.admin')

@section('title', 'Kelola Petugas - Admin HAMP 2026')

@section('content')
<div class="stack">
    <div>
        <h1 class="page-title">Data Petugas &amp; Tarif HOK</h1>
        <p class="page-subtitle">
            Tarif HOK default saat ini: <strong>Rp {{ number_format($setting->default_upah_hok, 0, ',', '.') }}/hari</strong>.
            Kosongkan tarif khusus bila petugas mengikuti tarif default.
        </p>
    </div>

    {{-- Form Tambah Petugas --}}
    <section class="card">
        <h2 class="section-title">Tambah Petugas Baru</h2>
        <form method="POST" action="{{ route('admin.petugas.store') }}">
            @csrf
            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="add_nama">Nama Lengkap</label>
                    <input id="add_nama" type="text" name="nama" class="form-control" value="{{ old('nama') }}" placeholder="Contoh: Slamet Riyadi" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="add_jabatan">Jabatan / Peran</label>
                    <input id="add_jabatan" type="text" name="jabatan" class="form-control" value="{{ old('jabatan') }}" placeholder="Kepala Tukang / Tukang / Pekerja">
                </div>
                <div class="form-group">
                    <label class="form-label" for="add_hp">No. HP (Opsional)</label>
                    <input id="add_hp" type="tel" name="no_hp" inputmode="tel" class="form-control" value="{{ old('no_hp') }}" placeholder="08xxxxxxxxxx">
                </div>
                <div class="form-group">
                    <label class="form-label" for="add_upah">Tarif HOK Khusus (Rp, Opsional)</label>
                    <input id="add_upah" type="number" name="upah_hok_khusus" inputmode="numeric" min="0" step="1000" class="form-control" value="{{ old('upah_hok_khusus') }}" placeholder="Kosong = ikut Rp {{ number_format($setting->default_upah_hok, 0, ',', '.') }}">
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Simpan Petugas Baru</button>
        </form>
    </section>

    {{-- Daftar Petugas --}}
    <section class="card">
        <h2 class="section-title">Daftar Petugas ({{ $petugasList->count() }})</h2>

        @if($petugasList->isEmpty())
            <div class="empty-state">Belum ada data petugas. Tambahkan petugas pertama di atas.</div>
        @else
            <div class="stack">
                @foreach($petugasList as $p)
                    <details class="card-tonal" style="border:1px solid var(--outline-variant);">
                        <summary style="list-style:none; cursor:pointer; display:flex; justify-content:space-between; align-items:center; gap:10px; min-height:48px;">
                            <div style="min-width:0;">
                                <div style="font-weight:700; font-size:15px;">{{ $p->nama }}</div>
                                <div class="muted" style="font-size:13px;">
                                    {{ $p->jabatan ?: 'Petugas Lapangan' }} &middot;
                                    <strong>Rp {{ number_format($p->effectiveUpahHok($setting), 0, ',', '.') }}/HOK</strong>
                                    ({{ $p->usesDefaultTarif() ? 'Tarif Default' : 'Tarif Khusus' }})
                                </div>
                            </div>
                            <div style="display:flex; align-items:center; gap:6px; flex-shrink:0;">
                                <span class="badge {{ $p->is_active ? 'badge-selesai' : 'badge-neutral' }}">
                                    {{ $p->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                                <span class="badge badge-primary">Edit</span>
                            </div>
                        </summary>

                        <div style="margin-top:14px; padding-top:14px; border-top:1px solid var(--outline-variant);">
                            <form method="POST" action="{{ route('admin.petugas.update', $p) }}">
                                @csrf
                                @method('PUT')

                                <div class="grid-2">
                                    <div class="form-group">
                                        <label class="form-label">Nama Lengkap</label>
                                        <input type="text" name="nama" class="form-control" value="{{ $p->nama }}" required>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Jabatan / Peran</label>
                                        <input type="text" name="jabatan" class="form-control" value="{{ $p->jabatan }}">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">No. HP</label>
                                        <input type="tel" name="no_hp" inputmode="tel" class="form-control" value="{{ $p->no_hp }}">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Tarif HOK Khusus (Rp)</label>
                                        <input type="number" name="upah_hok_khusus" inputmode="numeric" min="0" step="1000" class="form-control" value="{{ $p->upah_hok_khusus }}" placeholder="Kosong = ikut tarif default">
                                    </div>
                                </div>

                                <label class="check-card" style="margin-bottom:10px;">
                                    <input type="checkbox" name="is_active" value="1" {{ $p->is_active ? 'checked' : '' }}>
                                    <div>
                                        <div style="font-weight:700; font-size:14px;">Petugas Aktif</div>
                                        <div class="muted" style="font-size:12px;">Petugas aktif otomatis muncul dan terpilih saat input absensi lapangan.</div>
                                    </div>
                                </label>

                                {{-- Checkbox Ubah HOK Historis --}}
                                <div class="card" style="background:var(--warning-container); border-color:#f4c48b; margin-bottom:12px;">
                                    <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer;">
                                        <input type="checkbox" name="update_historical_hok" value="1" class="hist-toggle" data-target="hist_date_{{ $p->id }}" style="width:22px; height:22px; margin-top:2px; accent-color:var(--primary);">
                                        <div>
                                            <div style="font-weight:700; font-size:14px; color:var(--on-warning-container);">
                                                Perbarui juga nilai HOK pada catatan absensi sebelumnya
                                            </div>
                                            <div style="font-size:12px; color:var(--on-warning-container); opacity:0.9;">
                                                Jika tidak dicentang, perubahan tarif hanya berlaku untuk absensi baru ke depan.
                                            </div>
                                        </div>
                                    </label>
                                    <div id="hist_date_{{ $p->id }}" style="display:none; margin-top:10px;">
                                        <label class="form-label" style="font-size:13px; color:var(--on-warning-container);">Mulai dari tanggal (opsional, kosong = semua catatan lama)</label>
                                        <input type="date" name="historical_start_date" class="form-control" style="background:#ffffff;">
                                    </div>
                                </div>

                                <div style="display:flex; flex-wrap:wrap; gap:8px;">
                                    <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                                </div>
                            </form>

                            <form method="POST" action="{{ route('admin.petugas.destroy', $p) }}" onsubmit="return confirm('Hapus atau nonaktifkan petugas {{ addslashes($p->nama) }}?')" style="margin-top:10px;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger-tonal btn-sm">
                                    {{ $p->catatan_kehadiran_count > 0 ? 'Nonaktifkan Petugas' : 'Hapus Petugas' }}
                                </button>
                            </form>
                        </div>
                    </details>
                @endforeach
            </div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('.hist-toggle').forEach((cb) => {
    cb.addEventListener('change', () => {
        const target = document.getElementById(cb.dataset.target);
        if (target) target.style.display = cb.checked ? 'block' : 'none';
    });
});
</script>
@endpush
