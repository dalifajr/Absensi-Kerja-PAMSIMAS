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
            <a href="{{ route('admin.rekap-hok.pdf', ['start_date' => $rekap['start_date'], 'end_date' => $rekap['end_date'], 'jenis' => $rekap['jenis']]) }}"
               data-export-download
               data-export-title="Menyiapkan PDF Rekap HOK..."
               data-export-desc="Menyusun tabel kehadiran, upah HOK, dan rincian kegiatan ke dokumen PDF."
               class="btn btn-primary btn-sm">Download PDF</a>
            <a href="{{ route('admin.rekap-hok.pdf', ['start_date' => $rekap['start_date'], 'end_date' => $rekap['end_date'], 'jenis' => $rekap['jenis'], 'mode' => 'preview']) }}" target="_blank" rel="noopener" class="btn btn-outlined btn-sm">Pratinjau PDF</a>
        </div>
    </div>

    {{-- Filter Rentang Tanggal & Jenis Pekerjaan --}}
    @php
        $periodBaseParams = ($activePreset ?? 'semua') !== 'custom'
            ? ['preset' => $activePreset ?? 'semua']
            : ['start_date' => $rekap['start_date'], 'end_date' => $rekap['end_date']];
    @endphp
    <section class="card no-print">
        <div class="chip-row" style="margin-bottom:10px;">
            <a href="{{ route('admin.rekap-hok.index', ['preset' => 'semua', 'jenis' => $rekap['jenis']]) }}" class="chip {{ ($activePreset ?? 'semua') === 'semua' ? 'is-active' : '' }}">Semua Periode</a>
            <a href="{{ route('admin.rekap-hok.index', ['preset' => 'bulan_ini', 'jenis' => $rekap['jenis']]) }}" class="chip {{ ($activePreset ?? '') === 'bulan_ini' ? 'is-active' : '' }}">Bulan Ini</a>
            <a href="{{ route('admin.rekap-hok.index', ['preset' => 'bulan_lalu', 'jenis' => $rekap['jenis']]) }}" class="chip {{ ($activePreset ?? '') === 'bulan_lalu' ? 'is-active' : '' }}">Bulan Lalu</a>
            <a href="{{ route('admin.rekap-hok.index', ['preset' => 'minggu', 'jenis' => $rekap['jenis']]) }}" class="chip {{ ($activePreset ?? '') === 'minggu' ? 'is-active' : '' }}">Minggu Ini</a>
        </div>
        <div class="chip-row" style="margin-bottom:12px;">
            <a href="{{ route('admin.rekap-hok.index', array_merge($periodBaseParams, ['jenis' => 'semua'])) }}" class="chip {{ $rekap['jenis'] === 'semua' ? 'is-active' : '' }}">Semua Pekerjaan</a>
            <a href="{{ route('admin.rekap-hok.index', array_merge($periodBaseParams, ['jenis' => 'sr'])) }}" class="chip {{ $rekap['jenis'] === 'sr' ? 'is-active' : '' }}">Khusus Pemasangan SR</a>
            <a href="{{ route('admin.rekap-hok.index', array_merge($periodBaseParams, ['jenis' => 'pipa'])) }}" class="chip {{ $rekap['jenis'] === 'pipa' ? 'is-active' : '' }}">Khusus Jalur Pipa</a>
        </div>
        <form method="GET" action="{{ route('admin.rekap-hok.index') }}" class="grid-2" style="align-items:end;">
            <input type="hidden" name="jenis" value="{{ $rekap['jenis'] }}">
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

    @if($rekap['outside_range_count'] > 0)
        <div class="alert alert-warning no-print" style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
            <span>Ada <strong>{{ $rekap['outside_range_count'] }} laporan kegiatan lain</strong> di luar rentang tanggal filter ini.</span>
            <a href="{{ route('admin.rekap-hok.index', ['preset' => 'semua', 'jenis' => $rekap['jenis']]) }}" class="btn btn-tonal btn-sm">Tampilkan Semua Periode</a>
        </div>
    @endif

    {{-- Kontrol Pagu Dana HOK (HAMP) --}}
    @if($hokBudget['is_configured'])
        @php
            $bClass = match($hokBudget['status_anggaran']) {
                'aman' => 'badge-selesai',
                'waspada' => 'badge-progres',
                'overbudget' => 'badge-danger',
                default => 'badge-neutral',
            };
        @endphp
        <section class="card">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:8px;">
                <div>
                    <div style="font-weight:800; font-size:14px;">Kontrol Pagu Dana HOK (Akumulasi Proyek)</div>
                    <div class="muted" style="font-size:12px;">
                        Dana HAMP: {{ $hokBudget['dana_program_hamp'] ? 'Rp ' . number_format($hokBudget['dana_program_hamp'], 0, ',', '.') : '-' }}
                        &middot; Pagu HOK ({{ $hokBudget['persen_alokasi_hok'] }}%): <strong>Rp {{ number_format($hokBudget['pagu_dana_hok'], 0, ',', '.') }}</strong>
                        &middot; Kuota: <strong>{{ number_format($hokBudget['kuota_hok_realistis'] ?? 0, 0, ',', '.') }} HOK</strong>
                    </div>
                </div>
                <span class="badge {{ $bClass }}">{{ $hokBudget['status_anggaran_label'] }}</span>
            </div>
            <div class="progress-track" style="margin-bottom:8px;">
                <div class="progress-fill {{ $hokBudget['status_anggaran'] === 'aman' ? 'is-success' : '' }}" style="width: {{ min(100, (float) $hokBudget['persen_serapan']) }}%; {{ $hokBudget['status_anggaran'] === 'overbudget' ? 'background:var(--error);' : ($hokBudget['status_anggaran'] === 'waspada' ? 'background:#d97706;' : '') }}"></div>
            </div>
            <div style="display:flex; justify-content:space-between; font-size:12px; flex-wrap:wrap; gap:8px;">
                <span>Terpakai: <strong>Rp {{ number_format($hokBudget['realisasi_upah_total'], 0, ',', '.') }}</strong> ({{ $hokBudget['realisasi_hok_total'] }} HOK &middot; {{ $hokBudget['persen_serapan'] }}%)</span>
                <span>Sisa Dana: <strong style="color:{{ $hokBudget['sisa_dana_hok'] < 0 ? 'var(--error)' : 'var(--tertiary)' }};">Rp {{ number_format($hokBudget['sisa_dana_hok'], 0, ',', '.') }}</strong> (&plusmn;{{ number_format($hokBudget['sisa_kuota_hok'] ?? 0, 0, ',', '.') }} HOK)</span>
            </div>
        </section>
    @endif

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

    {{-- Tabel Rekap HOK & Upah (Dapat Digeser Kiri-Kanan di Smartphone) --}}
    @if($rekap['rows']->isEmpty())
        <div class="empty-state">Belum ada data petugas.</div>
    @else
        <section class="table-scroll-container">
            <div class="table-scroll-hint no-print">&larr; Geser tabel ke kiri / kanan untuk melihat seluruh kolom &rarr;</div>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th class="sticky-col">Nama Petugas</th>
                        <th>Jabatan</th>
                        <th>Tarif HOK Aktif</th>
                        <th style="text-align:center;">Hari Hadir (HOK)</th>
                        <th style="text-align:center;">Total Kegiatan</th>
                        <th style="text-align:right;">Estimasi Dibayarkan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rekap['rows'] as $i => $row)
                        <tr>
                            <td>{{ $i + 1 }}</td>
                            <td class="sticky-col">
                                <strong>{{ $row['petugas']->nama }}</strong>
                                @if(! $row['petugas']->is_active)
                                    <span class="badge badge-neutral">Nonaktif</span>
                                @endif
                            </td>
                            <td>{{ $row['petugas']->jabatan ?: '-' }}</td>
                            <td>
                                Rp {{ number_format($row['tarif_aktif'], 0, ',', '.') }}
                                <span class="muted" style="font-size:11px;">({{ $row['pakai_tarif_default'] ? 'Default' : 'Khusus' }})</span>
                            </td>
                            <td style="text-align:center;">
                                <strong>{{ $row['jumlah_hok'] }}</strong> HOK
                                @if($row['hari_sr'] > 0 || $row['hari_pipa'] > 0)
                                    <div class="muted" style="font-size:11px;">SR: {{ $row['hari_sr'] }} hr &middot; Pipa: {{ $row['hari_pipa'] }} hr</div>
                                @endif
                            </td>
                            <td style="text-align:center;">
                                {{ $row['jumlah_kegiatan'] }}
                                @if($row['jumlah_kegiatan'] > 0)
                                    <div class="muted" style="font-size:11px;">{{ $row['jumlah_kegiatan_sr'] }} SR / {{ $row['jumlah_kegiatan_pipa'] }} Pipa</div>
                                @endif
                            </td>
                            <td style="text-align:right; font-weight:800; color:var(--primary);">
                                Rp {{ number_format($row['estimasi_upah'], 0, ',', '.') }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr style="background:var(--surface-container-low); font-weight:800;">
                        <td></td>
                        <td class="sticky-col">TOTAL KESELURUHAN</td>
                        <td></td>
                        <td></td>
                        <td style="text-align:center;">{{ $rekap['grand_total_hok'] }} HOK</td>
                        <td style="text-align:center;">{{ $rekap['grand_total_kegiatan'] }}</td>
                        <td style="text-align:right; font-size:16px; color:var(--primary);">
                            Rp {{ number_format($rekap['grand_total_upah'], 0, ',', '.') }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </section>

        {{-- Tabel Rincian Kegiatan per Tanggal (Kronologis, Tanpa Duplikasi) --}}
        <section class="stack" style="gap:8px;">
            <div style="display:flex; justify-content:space-between; align-items:baseline; gap:8px; flex-wrap:wrap;">
                <h2 class="section-title" style="margin:0;">Rincian Kegiatan per Tanggal</h2>
                <span class="muted" style="font-size:12px;">{{ $rekap['daily_activities']->count() }} kegiatan pada periode ini</span>
            </div>

            @if($rekap['daily_activities']->isEmpty())
                <div class="empty-state">Belum ada kegiatan tercatat pada rentang tanggal ini.</div>
            @else
                <div class="table-scroll-container">
                    <div class="table-scroll-hint no-print">&larr; Geser tabel ke kiri / kanan untuk melihat seluruh kolom &rarr;</div>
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

    <p class="muted" style="font-size:12px;">
        @if($rekap['hok_mode'] === \App\Models\ProjectSetting::HOK_MODE_PER_JENIS)
            Catatan perhitungan: Mode aktif adalah <strong>Terpisah per Jenis Pekerjaan</strong> (Pemasangan SR dan Jalur Pipa pada tanggal yang sama dihitung masing-masing 1 HOK; dapat diubah di menu Pengaturan).
        @else
            Catatan perhitungan: Mode aktif adalah <strong>1 Hari = 1 HOK</strong> (SR maupun Jalur Pipa sama-sama dihitung HOK penuh; jika seorang petugas mengikuti keduanya pada tanggal yang sama, tetap dihitung 1 HOK untuk tanggal tersebut. Mode dapat diubah di Pengaturan).
        @endif
    </p>
</div>
@endsection
