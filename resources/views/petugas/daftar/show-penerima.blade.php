@extends('layouts.app')

@section('title', $penerima->nama . ' - Detail Penerima HAMP 2026')

@section('content')
<div class="stack">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
        <a href="{{ route('petugas.daftar', ['tab' => 'penerima']) }}" class="btn btn-outlined btn-sm">&larr; Kembali</a>
        @if($activeTodaySession)
            <a href="{{ route('petugas.absensi.resume', $activeTodaySession) }}" class="btn btn-primary btn-sm">+ Lanjutkan Pekerjaan Hari Ini</a>
        @else
            <a href="{{ route('petugas.absensi.create', ['penerima_id' => $penerima->id]) }}" class="btn btn-primary btn-sm">Input Kerja SR Ini</a>
        @endif
    </div>

    @if($activeTodaySession)
        <div class="alert alert-info" style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
            <span>Ada sesi pekerjaan <strong>Sedang Berjalan</strong> hari ini untuk {{ $penerima->nama }}. Lanjutkan langsung tanpa absen ulang!</span>
            <form method="POST" action="{{ route('petugas.absensi.selesai', $activeTodaySession) }}" style="margin:0;">
                @csrf
                <button type="submit" class="btn btn-success btn-sm">Selesai Hari Ini</button>
            </form>
        </div>
    @endif

    @php($prog = $penerima->srProgress())
    <section class="card">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
            <div>
                <div class="muted" style="font-size:12px; font-weight:700;">
                    PENERIMA MANFAAT {{ $penerima->no_urut_pdf ? '#' . $penerima->no_urut_pdf : '' }}
                </div>
                <h1 class="page-title" style="margin-top:2px;">{{ $penerima->nama }}</h1>
                <div class="muted" style="font-size:14px;">{{ $penerima->fullLokasi() }}</div>
                <div class="muted" style="font-size:13px; margin-top:4px;">ID CPM: {{ $penerima->maskedIdCpm() }}</div>
            </div>
            <span class="badge badge-{{ $penerima->status }}">{{ $penerima->statusLabel() }}</span>
        </div>

        {{-- Progress Persentase & Checklist 5 Tahap SR --}}
        <div class="card-tonal" style="margin-top:14px;">
            <div style="display:flex; justify-content:space-between; align-items:baseline; gap:8px; margin-bottom:6px;">
                <strong style="font-size:14px;">Progres Tahapan SR ({{ $prog['completed_count'] }}/{{ $prog['total'] }})</strong>
                <strong style="font-size:1.15rem; color:{{ $prog['percent'] >= 100 ? 'var(--tertiary)' : 'var(--primary)' }};">{{ $prog['percent'] }}%</strong>
            </div>
            <div class="progress-track" style="margin-bottom:12px;">
                <div class="progress-fill {{ $prog['percent'] >= 100 ? 'is-success' : '' }}" style="width: {{ $prog['percent'] }}%;"></div>
            </div>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:6px;">
                @foreach(\App\Models\AbsensiKegiatan::TAHAP_SR as $idx => $tahap)
                    @php($done = in_array($tahap, $prog['completed'], true))
                    <div style="display:flex; align-items:center; gap:6px; font-size:12px; padding:6px 8px; border-radius:8px; background:{{ $done ? 'var(--tertiary-container)' : 'var(--surface-container-lowest)' }}; color:{{ $done ? 'var(--on-tertiary-container)' : 'var(--on-surface-variant)' }}; font-weight:{{ $done ? '700' : '500' }};">
                        <span>{{ $done ? '✓' : ($idx + 1) . '.' }}</span>
                        <span>{{ $tahap }}</span>
                    </div>
                @endforeach
            </div>
        </div>

        @if($penerima->tanggal_selesai)
            <div class="alert alert-success" style="margin:12px 0 0;">
                Pemasangan SR selesai pada {{ $penerima->tanggal_selesai->translatedFormat('d M Y') }}.
            </div>
        @endif
    </section>

    <section class="stack">
        <h2 class="section-title" style="margin:0;">Riwayat Pekerjaan &amp; Dokumentasi ({{ $penerima->absensiKegiatan->count() }})</h2>

        @if($penerima->absensiKegiatan->isEmpty())
            <div class="empty-state">
                <div style="font-weight:700; margin-bottom:4px;">Belum ada laporan pemasangan</div>
                <p class="muted" style="margin:0 0 12px; font-size:14px;">Klik tombol di bawah untuk mulai mencatat absensi dan foto pemasangan SR ini.</p>
                <a href="{{ route('petugas.absensi.create', ['penerima_id' => $penerima->id]) }}" class="btn btn-primary btn-sm">Catat Pemasangan SR</a>
            </div>
        @else
            @foreach($penerima->absensiKegiatan as $k)
                <article class="card">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                        <div style="display:flex; flex-wrap:wrap; align-items:center; gap:6px;">
                            <strong>{{ $k->tanggal->translatedFormat('d M Y') }}</strong>
                            @foreach($k->allTahap() as $th)
                                <span class="badge badge-primary">{{ $th }}</span>
                            @endforeach
                        </div>
                        @if($k->status_sr_hasil)
                            <span class="badge badge-{{ $k->status_sr_hasil }}">{{ ucfirst($k->status_sr_hasil) }}</span>
                        @endif
                    </div>
                    <p style="margin:8px 0; font-size:14px;">{{ $k->detail_kegiatan }}</p>
                    <div class="muted" style="font-size:12px; margin-bottom:10px;">
                        Petugas ({{ $k->petugas->count() }}): <strong>{{ $k->petugas->pluck('nama')->implode(', ') }}</strong>
                    </div>

                    @if($k->fotoKegiatan->isNotEmpty())
                        <div class="photo-grid">
                            @foreach($k->fotoKegiatan as $foto)
                                @php($capStage = $foto->tahap_pekerjaan ?: $k->tahap_pekerjaan)
                                @php($capText = $penerima->nama . ($capStage ? ' - ' . $capStage : '') . ' (' . $k->tanggal->translatedFormat('d M Y') . ')')
                                <button type="button" class="photo-thumb-card" style="padding:0; border:none; cursor:pointer;" data-lightbox-src="{{ $foto->url() }}" data-lightbox-caption="{{ $capText }}">
                                    <img src="{{ $foto->url() }}" alt="Foto SR {{ $penerima->nama }}" loading="lazy">
                                    @if($capStage)
                                        <span style="position:absolute; left:6px; bottom:6px; right:6px; background:rgba(15,23,42,0.82); color:#fff; font-size:11px; font-weight:700; padding:3px 6px; border-radius:6px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $capStage }}</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @endif
                    @if($k->isBerjalan() && $k->isToday())
                        <div style="margin-top:10px; padding-top:8px; border-top:1px solid var(--surface-container-high); display:flex; gap:8px; flex-wrap:wrap;">
                            <a href="{{ route('petugas.absensi.resume', $k) }}" class="btn btn-primary btn-sm" style="flex:1;">+ Lanjutkan Foto</a>
                            <form method="POST" action="{{ route('petugas.absensi.selesai', $k) }}" style="margin:0; flex:1;">
                                @csrf
                                <button type="submit" class="btn btn-success btn-sm btn-full">Selesai Hari Ini</button>
                            </form>
                        </div>
                    @elseif($k->isBerjalan())
                        <div style="margin-top:10px; padding-top:8px; border-top:1px solid var(--surface-container-high); display:flex; gap:8px; flex-wrap:wrap;">
                            <form method="POST" action="{{ route('petugas.absensi.selesai', $k) }}" style="margin:0; flex:1;">
                                @csrf
                                <button type="submit" class="btn btn-success btn-sm btn-full">Tandai Selesai (Sesi Kemarin)</button>
                            </form>
                        </div>
                    @endif
                </article>
            @endforeach
        @endif
    </section>
</div>
@endsection
