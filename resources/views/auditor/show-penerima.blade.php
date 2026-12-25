@extends('layouts.auditor')

@section('title', 'Dokumentasi SR: ' . $penerima->nama)

@section('content')
@php
    $activeAuditorView = 'pekerjaan';
    $prog = $penerima->srProgress();
@endphp
<div class="stack">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
        <a href="{{ route('auditor.report', ['token' => $shareLink->token, 'view' => 'pekerjaan', 'tab' => 'penerima']) }}" class="btn btn-outlined btn-sm">&larr; Kembali ke Pekerjaan</a>
        <span class="badge badge-{{ $penerima->status }}">{{ $penerima->statusLabel() }}</span>
    </div>

    <section class="card">
        <h1 class="page-title" style="margin:0 0 4px;">
            {{ $penerima->no_urut_pdf ? '#' . $penerima->no_urut_pdf . ' ' : '' }}{{ $penerima->nama }}
        </h1>
        <div class="muted" style="font-size:13px;">
            ID CPM: <strong>{{ $penerima->maskedIdCpm() }}</strong>
            &middot; {{ $penerima->lokasi_titik ?: ('Desa ' . $penerima->desa . ', Kec. ' . $penerima->kecamatan) }}
        </div>

        <div style="margin-top:12px;">
            <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:4px;">
                <span>Kelengkapan {{ $prog['total'] }} Tahap Dokumentasi SR</span>
                <strong>{{ $prog['percent'] }}% ({{ $prog['completed_count'] }}/{{ $prog['total'] }})</strong>
            </div>
            <div class="progress-track">
                <div class="progress-fill {{ $prog['percent'] >= 100 ? 'is-success' : '' }}" style="width: {{ $prog['percent'] }}%;"></div>
            </div>
        </div>

        <div class="grid-2" style="margin-top:12px; gap:8px;">
            @foreach(\App\Models\AbsensiKegiatan::TAHAP_SR as $idx => $tahap)
                @php
                    $done = in_array($tahap, $prog['completed'], true);
                @endphp
                <div style="padding:8px 10px; border-radius:10px; font-size:12px; background:{{ $done ? 'var(--tertiary-container)' : 'var(--surface-container-low)' }}; color:{{ $done ? 'var(--on-tertiary-container)' : 'var(--on-surface-variant)' }};">
                    <strong>{{ $done ? '✓' : ($idx + 1) . '.' }}</strong> {{ $tahap }}
                </div>
            @endforeach
        </div>
    </section>

    <section class="stack" style="gap:10px;">
        <h2 class="section-title" style="margin:0;">Riwayat Dokumentasi Foto ({{ $penerima->absensiKegiatan->count() }} laporan)</h2>

        @if($penerima->absensiKegiatan->isEmpty())
            <div class="empty-state">Belum ada dokumentasi pekerjaan untuk penerima manfaat ini.</div>
        @else
            @foreach($penerima->absensiKegiatan as $keg)
                <article class="card">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:6px;">
                        <strong>{{ $keg->tanggal->translatedFormat('d M Y') }}</strong>
                        @if($keg->lokasi_titik)
                            <span class="muted" style="font-size:12px;">{{ $keg->lokasi_titik }}</span>
                        @endif
                    </div>

                    @if(count($keg->allTahap()) > 0)
                        <div style="display:flex; flex-wrap:wrap; gap:5px; margin-bottom:8px;">
                            @foreach($keg->allTahap() as $t)
                                <span class="badge badge-selesai">{{ $t }}</span>
                            @endforeach
                        </div>
                    @endif

                    @if($keg->detail_kegiatan)
                        <p style="margin:0 0 8px; font-size:14px;">{{ $keg->detail_kegiatan }}</p>
                    @endif

                    @if($keg->fotoKegiatan->isNotEmpty())
                        <div class="photo-grid">
                            @foreach($keg->fotoKegiatan as $foto)
                                @php
                                    $fotoUrl = route('auditor.foto.show', ['token' => $shareLink->token, 'foto' => $foto->id]);
                                    $cap = ($foto->tahap_pekerjaan ? $foto->tahap_pekerjaan . ' — ' : '')
                                        . $penerima->nama . ' (' . $keg->tanggal->translatedFormat('d M Y') . ')';
                                @endphp
                                <button type="button" class="photo-thumb-card" style="padding:0; border:none; cursor:pointer;" data-lightbox-src="{{ $fotoUrl }}" data-lightbox-caption="{{ $cap }}">
                                    <img src="{{ $fotoUrl }}" alt="Dokumentasi {{ $foto->tahap_pekerjaan }}" loading="lazy">
                                    @if($foto->tahap_pekerjaan)
                                        <span class="photo-size-badge">{{ $foto->tahap_pekerjaan }}</span>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @endif
                </article>
            @endforeach
        @endif
    </section>
</div>
@endsection
