@extends('layouts.admin')

@section('title', 'Rekap HOK & Estimasi Pembayaran - Admin HAMP 2026')

@section('content')
<div class="stack">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
        <div>
            <h1 class="page-title">Rekap HOK &amp; Estimasi Pembayaran</h1>
            <p class="page-subtitle">
                Periode: <strong>{{ \Carbon\Carbon::parse($rekap['start_date'])->translatedFormat('d M Y') }}</strong>
                s/d <strong>{{ \Carbon\Carbon::parse($rekap['end_date'])->translatedFormat('d M Y') }}</strong>
            </p>
        </div>
        <div class="no-print" style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="{{ route('admin.rekap-hok.export', ['start_date' => $rekap['start_date'], 'end_date' => $rekap['end_date']]) }}" class="btn btn-tonal btn-sm">Export CSV</a>
            <button type="button" onclick="window.print()" class="btn btn-outlined btn-sm">Cetak / PDF</button>
        </div>
    </div>

    {{-- Filter Rentang Tanggal --}}
    <section class="card no-print">
        <div class="chip-row" style="margin-bottom:12px;">
            <a href="{{ route('admin.rekap-hok.index') }}" class="chip">Bulan Ini</a>
            <a href="{{ route('admin.rekap-hok.index', ['preset' => 'minggu']) }}" class="chip">Minggu Ini</a>
            <a href="{{ route('admin.rekap-hok.index', ['preset' => 'semua']) }}" class="chip">Sejak Awal Proyek</a>
        </div>
        <form method="GET" action="{{ route('admin.rekap-hok.index') }}" class="grid-2" style="align-items:end;">
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label" for="start_date">Dari Tanggal</label>
                <input id="start_date" type="date" name="start_date" class="form-control" value="{{ $rekap['start_date'] }}">
            </div>
            <div class="form-group" style="margin-bottom:0;">
                <label class="form-label" for="end_date">Sampai Tanggal</label>
                <input id="end_date" type="date" name="end_date" class="form-control" value="{{ $rekap['end_date'] }}">
            </div>
            <button type="submit" class="btn btn-primary btn-full" style="grid-column: 1 / -1;">Terapkan Periode</button>
        </form>
    </section>

    {{-- Grand Total Card --}}
    <section class="card-primary-tonal">
        <div class="grid-stats" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
            <div>
                <div style="font-size:12px; font-weight:700; opacity:0.85;">ESTIMASI TOTAL DIBAYARKAN</div>
                <div style="font-size:clamp(1.35rem, 5vw, 1.9rem); font-weight:800; margin-top:4px;">
                    Rp {{ number_format($rekap['grand_total_upah'], 0, ',', '.') }}
                </div>
            </div>
            <div>
                <div style="font-size:12px; font-weight:700; opacity:0.85;">TOTAL HOK TERCATAT</div>
                <div style="font-size:clamp(1.35rem, 5vw, 1.9rem); font-weight:800; margin-top:4px;">
                    {{ $rekap['grand_total_hok'] }} Hari
                </div>
                <div style="font-size:12px; opacity:0.85;">Dari {{ $rekap['grand_total_kegiatan'] }} entri kegiatan</div>
            </div>
        </div>
    </section>

    {{-- Mobile Cards (Smartphone) --}}
    <div class="mobile-card-list">
        @forelse($rekap['rows'] as $row)
            <details class="card" style="padding:14px;">
                <summary style="list-style:none; cursor:pointer;">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                        <div>
                            <div style="font-weight:700; font-size:15px;">{{ $row['petugas']->nama }}</div>
                            <div class="muted" style="font-size:12px;">
                                {{ $row['petugas']->jabatan ?: 'Petugas' }} &middot;
                                Tarif Rp {{ number_format($row['tarif_aktif'], 0, ',', '.') }}/HOK
                            </div>
                        </div>
                        <div style="text-align:right;">
                            <div style="font-weight:800; color:var(--primary); font-size:15px;">
                                Rp {{ number_format($row['estimasi_upah'], 0, ',', '.') }}
                            </div>
                            <div class="muted" style="font-size:12px;">{{ $row['jumlah_hok'] }} HOK ({{ $row['jumlah_kegiatan'] }} keg.)</div>
                        </div>
                    </div>
                </summary>

                @if($row['rincian_harian']->isNotEmpty())
                    <div style="margin-top:12px; padding-top:10px; border-top:1px solid var(--surface-container-high);" class="stack">
                        @foreach($row['rincian_harian'] as $hari)
                            <div class="card-tonal" style="padding:10px 12px; font-size:13px;">
                                <div style="display:flex; justify-content:space-between; font-weight:700;">
                                    <span>{{ \Carbon\Carbon::parse($hari['tanggal'])->translatedFormat('d M Y') }}</span>
                                    <span>Rp {{ number_format($hari['upah'], 0, ',', '.') }}</span>
                                </div>
                                <div class="muted" style="font-size:12px; margin-top:4px;">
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
        @empty
            <div class="empty-state">Belum ada data petugas.</div>
        @endforelse
    </div>

    {{-- Desktop & Print Table --}}
    <section class="card desktop-table-wrap" style="padding:0; overflow:hidden;">
        <table class="data-table">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Petugas</th>
                    <th>Jabatan</th>
                    <th>Tarif HOK Aktif</th>
                    <th>Hari Hadir (HOK)</th>
                    <th>Total Kegiatan</th>
                    <th style="text-align:right;">Estimasi Dibayarkan</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rekap['rows'] as $i => $row)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>
                            <strong>{{ $row['petugas']->nama }}</strong>
                            @if(! $row['petugas']->is_active)
                                <span class="badge badge-neutral">Nonaktif</span>
                            @endif
                        </td>
                        <td>{{ $row['petugas']->jabatan ?: '-' }}</td>
                        <td>
                            Rp {{ number_format($row['tarif_aktif'], 0, ',', '.') }}
                            <div class="muted" style="font-size:11px;">{{ $row['pakai_tarif_default'] ? 'Default' : 'Khusus' }}</div>
                        </td>
                        <td><strong>{{ $row['jumlah_hok'] }}</strong> HOK</td>
                        <td>{{ $row['jumlah_kegiatan'] }}</td>
                        <td style="text-align:right; font-weight:800; color:var(--primary);">
                            Rp {{ number_format($row['estimasi_upah'], 0, ',', '.') }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr style="background:var(--surface-container-low); font-weight:800;">
                    <td colspan="4">TOTAL KESELURUHAN</td>
                    <td>{{ $rekap['grand_total_hok'] }} HOK</td>
                    <td>{{ $rekap['grand_total_kegiatan'] }}</td>
                    <td style="text-align:right; font-size:16px; color:var(--primary);">
                        Rp {{ number_format($rekap['grand_total_upah'], 0, ',', '.') }}
                    </td>
                </tr>
            </tfoot>
        </table>
    </section>

    <p class="muted" style="font-size:12px;">
        Catatan perhitungan: Jika seorang petugas mengikuti lebih dari satu pekerjaan pada tanggal yang sama, kehadiran tetap dihitung <strong>1 HOK</strong> untuk tanggal tersebut.
    </p>
</div>
@endsection
