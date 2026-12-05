@extends('layouts.app')

@section('title', 'Rekap Absensi Petugas - HAMP 2026')

@section('content')
<div class="stack">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
        <div>
            <h1 class="page-title">Rekap Absensi Petugas</h1>
            <p class="page-subtitle">
                Periode {{ \Carbon\Carbon::parse($rekap['start_date'])->translatedFormat('d M Y') }}
                s/d {{ \Carbon\Carbon::parse($rekap['end_date'])->translatedFormat('d M Y') }}
            </p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="{{ route('petugas.rekap.pdf', ['start_date' => $rekap['start_date'], 'end_date' => $rekap['end_date'], 'jenis' => $rekap['jenis']]) }}"
               data-export-download
               data-export-title="Menyiapkan PDF Rekap Absensi..."
               data-export-desc="Menyusun rekap hari hadir tim dan rincian kegiatan ke dokumen PDF."
               class="btn btn-primary btn-sm">Download PDF</a>
            <a href="{{ route('petugas.rekap.pdf', ['start_date' => $rekap['start_date'], 'end_date' => $rekap['end_date'], 'jenis' => $rekap['jenis'], 'mode' => 'preview']) }}" target="_blank" rel="noopener" class="btn btn-outlined btn-sm">Pratinjau PDF</a>
        </div>
    </div>

    @php
        $periodBaseParams = ($activePreset ?? 'semua') !== 'custom'
            ? ['preset' => $activePreset ?? 'semua']
            : ['start_date' => $rekap['start_date'], 'end_date' => $rekap['end_date']];
    @endphp
    <section class="card">
        <div class="chip-row" style="margin-bottom:10px;">
            <a href="{{ route('petugas.rekap', ['preset' => 'semua', 'jenis' => $rekap['jenis']]) }}" class="chip {{ ($activePreset ?? 'semua') === 'semua' ? 'is-active' : '' }}">Semua Periode</a>
            <a href="{{ route('petugas.rekap', ['preset' => 'bulan_ini', 'jenis' => $rekap['jenis']]) }}" class="chip {{ ($activePreset ?? '') === 'bulan_ini' ? 'is-active' : '' }}">Bulan Ini</a>
            <a href="{{ route('petugas.rekap', ['preset' => 'bulan_lalu', 'jenis' => $rekap['jenis']]) }}" class="chip {{ ($activePreset ?? '') === 'bulan_lalu' ? 'is-active' : '' }}">Bulan Lalu</a>
            <a href="{{ route('petugas.rekap', ['preset' => 'minggu', 'jenis' => $rekap['jenis']]) }}" class="chip {{ ($activePreset ?? '') === 'minggu' ? 'is-active' : '' }}">Minggu Ini</a>
        </div>
        <div class="chip-row" style="margin-bottom:12px;">
            <a href="{{ route('petugas.rekap', array_merge($periodBaseParams, ['jenis' => 'semua'])) }}" class="chip {{ $rekap['jenis'] === 'semua' ? 'is-active' : '' }}">Semua Pekerjaan</a>
            <a href="{{ route('petugas.rekap', array_merge($periodBaseParams, ['jenis' => 'sr'])) }}" class="chip {{ $rekap['jenis'] === 'sr' ? 'is-active' : '' }}">Pemasangan SR</a>
            <a href="{{ route('petugas.rekap', array_merge($periodBaseParams, ['jenis' => 'pipa'])) }}" class="chip {{ $rekap['jenis'] === 'pipa' ? 'is-active' : '' }}">Jalur Pipa</a>
        </div>
        <form method="GET" action="{{ route('petugas.rekap') }}" class="grid-2" style="align-items:end;">
            <input type="hidden" name="jenis" value="{{ $rekap['jenis'] }}">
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

    @if($rekap['outside_range_count'] > 0)
        <div class="alert alert-warning" style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
            <span>Ada <strong>{{ $rekap['outside_range_count'] }} laporan kegiatan lain</strong> di luar rentang tanggal ini.</span>
            <a href="{{ route('petugas.rekap', ['preset' => 'semua', 'jenis' => $rekap['jenis']]) }}" class="btn btn-tonal btn-sm">Semua Periode</a>
        </div>
    @endif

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
                            <td style="text-align:center;">
                                <span class="badge badge-primary">{{ $row['jumlah_hok'] }} Hari</span>
                                @if($row['hari_sr'] > 0 || $row['hari_pipa'] > 0)
                                    <div class="muted" style="font-size:11px; margin-top:2px;">SR: {{ $row['hari_sr'] }} &middot; Pipa: {{ $row['hari_pipa'] }}</div>
                                @endif
                            </td>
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

        {{-- Tabel Rincian Kegiatan per Tanggal (Kronologis, Tanpa Duplikasi) --}}
        <section class="stack" style="gap:8px;">
            <div style="display:flex; justify-content:space-between; align-items:baseline; gap:8px; flex-wrap:wrap;">
                <h2 class="section-title" style="margin:0;">Rincian Kegiatan per Tanggal</h2>
                <span class="muted" style="font-size:12px;">{{ $rekap['daily_activities']->count() }} kegiatan</span>
            </div>

            @if($rekap['daily_activities']->isEmpty())
                <div class="empty-state">Belum ada kegiatan tercatat pada rentang tanggal ini.</div>
            @else
                <div class="table-scroll-container">
                    <div class="table-scroll-hint">&larr; Geser tabel ke kiri / kanan untuk melihat seluruh kolom &rarr;</div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="sticky-col">Tanggal</th>
                                <th>Jenis</th>
                                <th>Penerima / Segmen &amp; Lokasi</th>
                                <th>Tahapan Pekerjaan</th>
                                <th>Petugas Hadir</th>
                                <th style="text-align:center;">Foto</th>
                                <th>Catatan / Meter Pipa</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rekap['daily_activities'] as $act)
                                <tr>
                                    <td class="sticky-col" style="white-space:nowrap;">
                                        <strong>{{ \Carbon\Carbon::parse($act['tanggal'])->translatedFormat('d M Y') }}</strong>
                                    </td>
                                    <td>
                                        <span class="badge {{ $act['is_sr'] ? 'badge-primary' : 'badge-neutral' }}">{{ $act['jenis'] }}</span>
                                    </td>
                                    <td class="wrap-cell">
                                        <strong>{{ $act['target'] }}</strong>
                                        @if($act['is_sr'] && $act['lokasi'] !== '-')
                                            <div class="muted" style="font-size:11px;">{{ $act['lokasi'] }}</div>
                                        @endif
                                    </td>
                                    <td class="wrap-cell">
                                        @if(! empty($act['tahapan']))
                                            <div style="display:flex; flex-wrap:wrap; gap:4px;">
                                                @foreach($act['tahapan'] as $tahap)
                                                    <span class="badge badge-selesai">{{ $tahap }}</span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="muted">-</span>
                                        @endif
                                    </td>
                                    <td class="wrap-cell" style="font-size:12px;">
                                        <strong>{{ $act['petugas_count'] }} orang</strong>
                                        @if(! empty($act['petugas_names']))
                                            <div class="muted">{{ implode(', ', $act['petugas_names']) }}</div>
                                        @endif
                                    </td>
                                    <td style="text-align:center;">{{ $act['jumlah_foto'] }}</td>
                                    <td class="wrap-cell" style="font-size:12px;">
                                        @if($act['panjang_pipa_meter'] !== null)
                                            <div><strong>{{ number_format($act['panjang_pipa_meter'], 1, ',', '.') }} m</strong></div>
                                        @endif
                                        {{ $act['catatan'] ?: '-' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
</div>
@endsection
