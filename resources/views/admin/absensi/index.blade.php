@extends('layouts.admin')

@section('title', 'Moderasi Log Absensi - Admin HAMP 2026')

@section('content')
<div class="stack">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
        <div>
            <h1 class="page-title">Moderasi Log Absensi &amp; Foto</h1>
            <p class="page-subtitle">Ekspor arsip pekerjaan &amp; foto terkelompok per penerima (ZIP), atau hapus laporan/foto yang tidak sesuai.</p>
        </div>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="{{ route('admin.ekspor-pekerjaan', ['scope' => 'semua']) }}" class="btn btn-primary btn-sm">Ekspor ZIP (Semua)</a>
            <a href="{{ route('admin.ekspor-pekerjaan', ['scope' => 'sr']) }}" class="btn btn-tonal btn-sm">ZIP Khusus SR</a>
            <a href="{{ route('admin.ekspor-pekerjaan', ['scope' => 'pipa']) }}" class="btn btn-outlined btn-sm">ZIP Khusus Pipa</a>
        </div>
    </div>

    <div class="chip-row">
        <a href="{{ route('admin.absensi.index') }}" class="chip {{ $jenis === '' ? 'is-active' : '' }}">Semua</a>
        <a href="{{ route('admin.absensi.index', ['jenis' => 'sr']) }}" class="chip {{ $jenis === 'sr' ? 'is-active' : '' }}">Pemasangan SR</a>
        <a href="{{ route('admin.absensi.index', ['jenis' => 'pipa']) }}" class="chip {{ $jenis === 'pipa' ? 'is-active' : '' }}">Jalur Pipa</a>
    </div>

    @if($kegiatanList->isEmpty())
        <div class="empty-state">Belum ada log absensi pekerjaan.</div>
    @else
        <div class="stack">
            @foreach($kegiatanList as $item)
                <article class="card">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px; flex-wrap:wrap;">
                        <div>
                            <span class="badge {{ $item->isSr() ? 'badge-primary' : 'badge-neutral' }}">{{ $item->jenisLabel() }}</span>
                            @if($item->tahap_pekerjaan)
                                <span class="badge badge-neutral">{{ $item->tahap_pekerjaan }}</span>
                            @endif
                            @if($item->status_sr_hasil)
                                <span class="badge badge-{{ $item->status_sr_hasil }}">{{ ucfirst($item->status_sr_hasil) }}</span>
                            @endif
                            <h2 style="margin:6px 0 2px; font-size:16px;">
                                @if($item->penerimaBantuan)
                                    {{ $item->penerimaBantuan->nama }}
                                @else
                                    Pemasangan Jalur Pipa {{ $item->panjang_pipa_meter ? '(' . number_format((float) $item->panjang_pipa_meter, 1, ',', '.') . ' m)' : '' }}
                                @endif
                            </h2>
                            <div class="muted" style="font-size:13px;">
                                {{ $item->tanggal->translatedFormat('d M Y') }} &middot; {{ $item->lokasi_titik ?: '-' }}
                            </div>
                        </div>

                        <form method="POST" action="{{ route('admin.absensi.destroy', $item) }}" onsubmit="return confirm('Hapus seluruh log absensi ini beserta semua fotonya?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger-tonal btn-sm">Hapus Log</button>
                        </form>
                    </div>

                    <p style="margin:10px 0; font-size:14px;">{{ $item->detail_kegiatan }}</p>

                    <div class="muted" style="font-size:12px; margin-bottom:10px;">
                        Petugas hadir ({{ $item->petugas->count() }}):
                        <strong>{{ $item->petugas->pluck('nama')->implode(', ') }}</strong>
                    </div>

                    @if($item->fotoKegiatan->isNotEmpty())
                        <div class="photo-grid">
                            @foreach($item->fotoKegiatan as $foto)
                                <div class="photo-thumb-card">
                                    <img src="{{ $foto->url() }}" alt="Foto kegiatan" loading="lazy">
                                    <form method="POST" action="{{ route('admin.foto.destroy', $foto) }}" onsubmit="return confirm('Hapus foto ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="photo-remove-btn" title="Hapus foto">&times;</button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </article>
            @endforeach
        </div>

        <div style="margin-top:12px;">
            {{ $kegiatanList->links() }}
        </div>
    @endif
</div>
@endsection
