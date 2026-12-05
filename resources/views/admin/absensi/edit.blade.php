@extends('layouts.admin')

@section('title', 'Edit Log Absensi - Admin HAMP 2026')

@section('content')
<div class="stack">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
        <div>
            <h1 class="page-title" style="margin:0;">Edit Log Absensi &amp; Pekerjaan</h1>
            <p class="page-subtitle">Perbaiki tanggal, petugas hadir, panjang pipa, atau label tahap foto tanpa perlu menghapus foto.</p>
        </div>
        <a href="{{ route('admin.absensi.index') }}" class="btn btn-outlined btn-sm">&larr; Kembali</a>
    </div>

    <form method="POST" action="{{ route('admin.absensi.update', $absensi) }}" class="stack">
        @csrf
        @method('PUT')

        <section class="card">
            <div style="display:flex; gap:6px; flex-wrap:wrap; margin-bottom:12px;">
                <span class="badge {{ $absensi->isSr() ? 'badge-primary' : 'badge-neutral' }}">{{ $absensi->jenisLabel() }}</span>
                <span class="badge {{ $absensi->isBerjalan() ? 'badge-progres' : 'badge-selesai' }}">{{ $absensi->sesiLabel() }}</span>
                @if($absensi->recorded_by)
                    <span class="badge badge-neutral">Sumber: {{ $absensi->recorded_by }}</span>
                @endif
            </div>

            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label" for="edit_tanggal">Tanggal Pekerjaan</label>
                    <input id="edit_tanggal" type="date" name="tanggal" max="{{ now()->toDateString() }}" class="form-control" value="{{ old('tanggal', $absensi->tanggal->toDateString()) }}" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="edit_status_sesi">Status Sesi Hari Ini</label>
                    <select id="edit_status_sesi" name="status_sesi" class="form-select">
                        <option value="berjalan" @selected(old('status_sesi', $absensi->status_sesi) === 'berjalan')>Sedang Berjalan (Bisa Dilanjutkan Petugas)</option>
                        <option value="selesai_hari_ini" @selected(old('status_sesi', $absensi->status_sesi) === 'selesai_hari_ini')>Selesai Hari Ini</option>
                    </select>
                </div>

                @if($absensi->isSr())
                    <div class="form-group" style="grid-column: 1 / -1;">
                        <label class="form-label" for="edit_penerima">Penerima Manfaat SR</label>
                        <select id="edit_penerima" name="penerima_bantuan_id" class="form-select" required>
                            @foreach($penerimaList as $p)
                                <option value="{{ $p->id }}" @selected((int) old('penerima_bantuan_id', $absensi->penerima_bantuan_id) === $p->id)>
                                    {{ $p->no_urut_pdf ? '#' . $p->no_urut_pdf . ' - ' : '' }}{{ $p->nama }}{{ $p->lokasi_titik ? ' (' . $p->lokasi_titik . ')' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <div class="form-group">
                        <label class="form-label" for="edit_panjang_pipa">Panjang Pipa Terpasang (Meter)</label>
                        <input id="edit_panjang_pipa" type="number" name="panjang_pipa_meter" inputmode="decimal" step="any" min="0" class="form-control" value="{{ old('panjang_pipa_meter', $absensi->panjang_pipa_meter) }}">
                    </div>
                @endif

                <div class="form-group" style="{{ $absensi->isSr() ? 'grid-column: 1 / -1;' : '' }}">
                    <label class="form-label" for="edit_lokasi">Lokasi / Segmen Titik</label>
                    <input id="edit_lokasi" type="text" name="lokasi_titik" class="form-control" value="{{ old('lokasi_titik', $absensi->lokasi_titik) }}">
                </div>
            </div>

            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label" for="edit_detail">Catatan Kegiatan</label>
                <textarea id="edit_detail" name="detail_kegiatan" class="form-textarea" required>{{ old('detail_kegiatan', $absensi->detail_kegiatan) }}</textarea>
            </div>
        </section>

        {{-- Koreksi Daftar Petugas Hadir (HOK) --}}
        <section class="card">
            <h2 class="section-title">Petugas yang Hadir (Otomatis Sinkron HOK)</h2>
            <p class="muted" style="font-size:12px; margin:-4px 0 10px;">
                Snapshot tarif HOK petugas lama tetap dipertahankan; petugas baru yang ditambahkan memakai tarif HOK aktif saat ini.
            </p>
            @php($selectedIds = array_map('intval', old('petugas_ids', $attachedPetugasIds)))
            <div class="grid-2">
                @foreach($petugasList as $p)
                    @php($checked = in_array($p->id, $selectedIds, true))
                    <label class="check-card {{ $checked ? 'is-selected' : '' }}">
                        <input type="checkbox" name="petugas_ids[]" value="{{ $p->id }}" {{ $checked ? 'checked' : '' }}>
                        <div style="min-width:0;">
                            <div style="font-weight:700; font-size:14px;">
                                {{ $p->nama }}
                                @if(! $p->is_active)
                                    <span class="badge badge-neutral">Nonaktif</span>
                                @endif
                            </div>
                            <div class="muted" style="font-size:12px;">{{ $p->jabatan ?: 'Petugas Lapangan' }}</div>
                        </div>
                    </label>
                @endforeach
            </div>
        </section>

        {{-- Koreksi Label Tahap per Foto --}}
        @if($absensi->fotoKegiatan->isNotEmpty())
            <section class="card">
                <h2 class="section-title">Label Tahap Dokumentasi Foto ({{ $absensi->fotoKegiatan->count() }})</h2>
                <p class="muted" style="font-size:12px; margin:-4px 0 10px;">
                    Ubah tahap foto jika petugas salah memilih tahap. Progres dan status SR akan otomatis dihitung ulang.
                </p>
                <div class="photo-grid">
                    @foreach($absensi->fotoKegiatan as $foto)
                        @php($curStage = old('photo_stages.' . $foto->id, $foto->tahap_pekerjaan ?: $absensi->tahap_pekerjaan))
                        <div class="photo-stage-item">
                            <div class="photo-thumb-card">
                                <img src="{{ $foto->url() }}" alt="Foto kegiatan" loading="lazy">
                            </div>
                            <div class="photo-stage-footer">
                                <select name="photo_stages[{{ $foto->id }}]" class="photo-stage-select">
                                    @foreach($stageOptions as $idx => $opt)
                                        <option value="{{ $opt }}" @selected($curStage === $opt)>{{ $idx + 1 }}. {{ $opt }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <button type="submit" class="btn btn-primary" style="flex:1;">Simpan Perubahan Log</button>
            <a href="{{ route('admin.absensi.index') }}" class="btn btn-outlined">Batal</a>
        </div>
    </form>

    @if($absensi->fotoKegiatan->isNotEmpty())
        <section class="card-tonal" style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
            <div style="font-size:13px;">
                <strong>Perbarui Watermark Foto Laporan Ini</strong>
                <div class="muted" style="font-size:12px;">Jika Anda baru saja memperbaiki alamat atau tahap foto, klik tombol ini untuk menerapkan ulang watermark bersih pada {{ $absensi->fotoKegiatan->count() }} foto laporan ini.</div>
            </div>
            <form method="POST" action="{{ route('admin.absensi.repair-watermarks', $absensi) }}" onsubmit="return confirm('Terapkan ulang watermark bersih pada seluruh foto laporan ini?')" style="margin:0;">
                @csrf
                <button type="submit" class="btn btn-tonal btn-sm">Terapkan Ulang Watermark</button>
            </form>
        </section>
    @endif
</div>
@endsection
