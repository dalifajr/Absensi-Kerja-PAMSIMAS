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
        {{-- Tabel Rekap Geser Kiri-Kanan di Smartphone --}}
        <section class="table-scroll-container">
            <div class="table-scroll-hint">&larr; Geser tabel ke kiri / kanan untuk melihat seluruh kolom &rarr;</div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th class="sticky-col">Nama Petugas</th>
                        <th>Jabatan</th>
                        <th style="text-align:center;">Hari Hadir (HOK)</th>
                        <th style="text-align:center;">Total Kegiatan</th>
                        <th>Daftar Tanggal Hadir</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rekap['rows'] as $i => $row)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td class="sticky-col"><strong>{{ $row['petugas']->nama }}</strong></td>
                            <td>{{ $row['petugas']->jabatan ?: '-' }}</td>
                            <td style="text-align:center;"><span class="badge badge-primary">{{ $row['jumlah_hok'] }} Hari</span></td>
                            <td style="text-align:center;">{{ $row['jumlah_kegiatan'] }}</td>
                            <td class="wrap-cell" style="font-size:12px;">
                                @if($row['rincian_harian']->isNotEmpty())
                                    {{ $row['rincian_harian']->map(fn($h) => \Carbon\Carbon::parse($h['tanggal'])->translatedFormat('d M'))->implode(', ') }}
                                @else
                                    <span class="muted">Belum hadir</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr style="background:var(--surface-container-low); font-weight:800;">
                        <td></td>
                        <td class="sticky-col">TOTAL TIM</td>
                        <td></td>
                        <td style="text-align:center;">{{ $rekap['grand_total_hok'] }} HOK</td>
                        <td style="text-align:center;">{{ $rekap['grand_total_kegiatan'] }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </section>

        {{-- Rincian Harian (Opsional Expand) --}}
        <details class="card" style="padding:14px;">
            <summary style="cursor:pointer; font-weight:700; font-size:14px;">Lihat Rincian Kegiatan per Tanggal</summary>
            <div class="stack" style="margin-top:12px;">
                @foreach($rekap['rows'] as $row)
                    @if($row['rincian_harian']->isNotEmpty())
                        <div class="card-tonal" style="padding:10px 12px; font-size:13px;">
                            <strong>{{ $row['petugas']->nama }} ({{ $row['jumlah_hok'] }} HOK)</strong>
                            <div class="muted" style="font-size:12px; margin-top:4px;">
                                @foreach($row['rincian_harian'] as $hari)
                                    <div style="margin-top:3px;">
                                        <strong>{{ \Carbon\Carbon::parse($hari['tanggal'])->translatedFormat('d M Y') }}:</strong>
                                        {{ collect($hari['kegiatan'])->map(fn($k) => $k['jenis'] . ($k['penerima'] ? ' (' . $k['penerima'] . ')' : ''))->implode('; ') }}
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
            </div>
        </details>
    @endif
</div>
@endsection
