@extends('layouts.app')

@section('title', 'Rekap Absensi Petugas - HAMP 2026')

@section('content')
<div class="stack">
    <div>
        <h1 class="page-title">Rekap Absensi Petugas</h1>
        <p class="page-subtitle">
            Periode {{ \Carbon\Carbon::parse($rekap['start_date'])->translatedFormat('d M Y') }}
            s/d {{ \Carbon\Carbon::parse($rekap['end_date'])->translatedFormat('d M Y') }}
        </p>
    </div>

    <section class="card">
        <form method="GET" action="{{ route('petugas.rekap') }}" class="grid-2" style="align-items:end;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label" for="p_start">Dari Tanggal</label>
                <input id="p_start" type="date" name="start_date" class="form-control" value="{{ $rekap['start_date'] }}">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label" for="p_end">Sampai Tanggal</label>
                <input id="p_end" type="date" name="end_date" class="form-control" value="{{ $rekap['end_date'] }}">
            </div>
            <button type="submit" class="btn btn-primary btn-full" style="grid-column:1 / -1;">Tampilkan Rekap</button>
        </form>
    </section>

    <div class="card-primary-tonal" style="display:flex; justify-content:space-between; align-items:center; gap:12px;">
        <div>
            <div style="font-size:12px; font-weight:700; opacity:0.85;">TOTAL HARI HADIR TIM</div>
            <div style="font-size:1.75rem; font-weight:800;">{{ $rekap['grand_total_hok'] }} HOK</div>
        </div>
        <div style="text-align:right; font-size:13px; opacity:0.9;">
            Dari {{ $rekap['grand_total_kegiatan'] }} catatan kegiatan
        </div>
    </div>

    @if($rekap['rows']->isEmpty())
        <div class="empty-state">Belum ada data petugas.</div>
    @else
        <div class="stack">
            @foreach($rekap['rows'] as $row)
                <details class="card" style="padding:14px;">
                    <summary style="list-style:none; cursor:pointer; display:flex; justify-content:space-between; align-items:center; gap:10px;">
                        <div>
                            <div style="font-weight:700; font-size:15px;">{{ $row['petugas']->nama }}</div>
                            <div class="muted" style="font-size:12px;">{{ $row['petugas']->jabatan ?: 'Petugas Lapangan' }}</div>
                        </div>
                        <div style="text-align:right;">
                            <span class="badge badge-primary" style="font-size:13px;">{{ $row['jumlah_hok'] }} Hari Hadir</span>
                            <div class="muted" style="font-size:11px; margin-top:2px;">{{ $row['jumlah_kegiatan'] }} kegiatan</div>
                        </div>
                    </summary>

                    @if($row['rincian_harian']->isNotEmpty())
                        <div class="stack" style="margin-top:12px; padding-top:10px; border-top:1px solid var(--surface-container-high);">
                            @foreach($row['rincian_harian'] as $hari)
                                <div class="card-tonal" style="padding:10px 12px; font-size:13px;">
                                    <strong>{{ \Carbon\Carbon::parse($hari['tanggal'])->translatedFormat('d M Y') }}</strong>
                                    <div class="muted" style="font-size:12px; margin-top:3px;">
                                        @foreach($hari['kegiatan'] as $k)
                                            <div>&bull; {{ $k['jenis'] }}{{ $k['penerima'] ? ': ' . $k['penerima'] : '' }}</div>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="muted" style="font-size:13px; margin:10px 0 0;">Belum ada kehadiran pada periode ini.</p>
                    @endif
                </details>
            @endforeach
        </div>
    @endif
</div>
@endsection
