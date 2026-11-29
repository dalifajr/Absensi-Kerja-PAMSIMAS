<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $includeFinancial ? 'Rekap Absensi & HOK' : 'Rekap Absensi Petugas' }} - {{ $setting->nama_proyek }}</title>
    <style>
        @page {
            margin: 13mm 13mm 17mm 13mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8.5pt;
            color: #191c20;
            line-height: 1.38;
            margin: 0;
        }
        .kop {
            border-bottom: 3px double #0b57d0;
            padding-bottom: 8px;
            margin-bottom: 11px;
        }
        .kop-table {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-org {
            font-size: 8.2pt;
            font-weight: bold;
            color: #44474e;
            letter-spacing: 0.4px;
            text-transform: uppercase;
        }
        .kop-title {
            font-size: 13pt;
            font-weight: bold;
            color: #0b57d0;
            margin: 2px 0;
        }
        .kop-sub {
            font-size: 8.5pt;
            color: #3c4043;
            margin: 0;
        }
        .kop-meta {
            text-align: right;
            vertical-align: top;
            font-size: 8pt;
            color: #44474e;
            width: 225px;
        }
        .doc-tag {
            display: inline-block;
            background: #e8f0fe;
            color: #0842a0;
            border: 1px solid #c4d7f5;
            padding: 2px 7px;
            border-radius: 3px;
            font-weight: bold;
            font-size: 7.5pt;
            margin-bottom: 4px;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 11px;
        }
        .meta-table td {
            padding: 6px 9px;
            background: #f4f7fc;
            border: 1px solid #d3e3fd;
            vertical-align: top;
        }
        .meta-label {
            font-size: 7pt;
            color: #44474e;
            text-transform: uppercase;
            font-weight: bold;
        }
        .meta-value {
            font-size: 11pt;
            font-weight: bold;
            color: #0b57d0;
            margin-top: 2px;
        }
        h2 {
            font-size: 9.8pt;
            color: #191c20;
            margin: 12px 0 6px 0;
            padding: 2px 0 2px 7px;
            border-left: 3px solid #0b57d0;
            page-break-after: avoid;
        }
        table.data {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        table.data thead {
            display: table-header-group;
        }
        table.data tfoot {
            display: table-row-group;
        }
        table.data tr {
            page-break-inside: avoid;
        }
        table.data th {
            background: #e8f0fe;
            color: #0842a0;
            font-weight: bold;
            text-align: left;
            padding: 5.5px 6.5px;
            border: 1px solid #bfd3f2;
            font-size: 7.8pt;
        }
        table.data td {
            padding: 4.8px 6.5px;
            border: 1px solid #d8dee6;
            vertical-align: top;
            font-size: 8pt;
        }
        table.data tbody tr:nth-child(even) {
            background: #f9fbfe;
        }
        table.data tfoot td {
            background: #edf2fa;
            font-weight: bold;
            border-top: 2px solid #0b57d0;
            font-size: 8.3pt;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .muted { color: #5f6368; font-size: 7.3pt; }
        .badge {
            display: inline-block;
            padding: 1px 5px;
            border-radius: 3px;
            font-size: 7.1pt;
            font-weight: bold;
        }
        .badge-sr { background: #d3e3fd; color: #041e49; }
        .badge-pipa { background: #e1e3e8; color: #1f1f1f; }
        .badge-stage { background: #e6f4ea; color: #137333; margin: 1px 2px 1px 0; }
        .note-box {
            margin-top: 6px;
            padding: 6px 9px;
            background: #f8f9fa;
            border: 1px solid #dde1e7;
            border-left: 3px solid #5f6368;
            font-size: 7.6pt;
            color: #44474e;
            page-break-inside: avoid;
        }
        .sign-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 16px;
            page-break-inside: avoid;
        }
        .sign-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 0 24px;
            font-size: 8.4pt;
        }
        .sign-space {
            height: 46px;
        }
    </style>
</head>
<body>
    <div class="kop">
        <table class="kop-table">
            <tr>
                <td>
                    <div class="kop-org">{{ $setting->nama_proyek }}</div>
                    <div class="kop-title">{{ $includeFinancial ? 'REKAPITULASI ABSENSI HOK & ESTIMASI UPAH' : 'REKAPITULASI ABSENSI KEHADIRAN PETUGAS' }}</div>
                    <p class="kop-sub">
                        Desa {{ $setting->desa_default }}, Kecamatan {{ $setting->kecamatan_default }}
                    </p>
                </td>
                <td class="kop-meta">
                    <div class="doc-tag">{{ $includeFinancial ? 'DOKUMEN LPJ ADMIN' : 'DOKUMEN LAPANGAN' }}</div>
                    <div>
                        Periode:
                        <strong>{{ \Carbon\Carbon::parse($rekap['start_date'])->translatedFormat('d M Y') }}</strong>
                        s/d
                        <strong>{{ \Carbon\Carbon::parse($rekap['end_date'])->translatedFormat('d M Y') }}</strong>
                    </div>
                    <div>Dicetak: {{ $generatedAt->translatedFormat('d M Y, H:i') }} WIB</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta-table">
        <tr>
            <td>
                <div class="meta-label">Total Hari Hadir (HOK)</div>
                <div class="meta-value">{{ $rekap['grand_total_hok'] }} Hari</div>
                <div class="muted">{{ $rekap['rows']->where('jumlah_hok', '>', 0)->count() }} petugas hadir</div>
            </td>
            <td>
                <div class="meta-label">Total Kegiatan Lapangan</div>
                <div class="meta-value">{{ $rekap['daily_activities']->count() }} Laporan</div>
                <div class="muted">{{ $rekap['grand_total_kegiatan'] }} entri kehadiran petugas</div>
            </td>
            @if($includeFinancial)
                <td>
                    <div class="meta-label">Estimasi Total Dibayarkan</div>
                    <div class="meta-value">Rp {{ number_format($rekap['grand_total_upah'], 0, ',', '.') }}</div>
                    <div class="muted">Tarif default: Rp {{ number_format($setting->default_upah_hok, 0, ',', '.') }}/HOK</div>
                </td>
            @endif
            @if($metrics)
                <td>
                    <div class="meta-label">Realisasi Proyek Saat Ini</div>
                    <div class="meta-value" style="color:#137333;">SR {{ $metrics['persen_sr'] }}%</div>
                    <div class="muted">{{ $metrics['sr_selesai'] }}/{{ $metrics['target_sr'] }} SR tuntas &middot; Pipa {{ number_format($metrics['total_pipa_meter'], 0, ',', '.') }} m</div>
                </td>
            @endif
        </tr>
    </table>

    <h2>1. Ringkasan Kehadiran &amp; {{ $includeFinancial ? 'Estimasi Upah HOK' : 'HOK Petugas' }}</h2>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 24px;" class="text-center">No</th>
                <th style="width: 138px;">Nama Petugas</th>
                <th style="width: 88px;">Jabatan</th>
                @if($includeFinancial)
                    <th style="width: 92px;" class="text-right">Tarif HOK</th>
                @endif
                <th style="width: 56px;" class="text-center">HOK</th>
                <th style="width: 52px;" class="text-center">Kegiatan</th>
                <th>Daftar Tanggal Hadir</th>
                @if($includeFinancial)
                    <th style="width: 105px;" class="text-right">Estimasi Dibayarkan</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($rekap['rows'] as $i => $row)
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td>
                        <strong>{{ $row['petugas']->nama }}</strong>
                        @if(! $row['petugas']->is_active)
                            <span class="muted">(Nonaktif)</span>
                        @endif
                    </td>
                    <td>{{ $row['petugas']->jabatan ?: '-' }}</td>
                    @if($includeFinancial)
                        <td class="text-right">
                            Rp {{ number_format($row['tarif_aktif'], 0, ',', '.') }}
                            <div class="muted">{{ $row['pakai_tarif_default'] ? 'Default' : 'Khusus' }}</div>
                        </td>
                    @endif
                    <td class="text-center"><strong>{{ $row['jumlah_hok'] }}</strong></td>
                    <td class="text-center">{{ $row['jumlah_kegiatan'] }}</td>
                    <td>
                        @if($row['rincian_harian']->isNotEmpty())
                            {{ $row['rincian_harian']->sortBy('tanggal')->map(fn($h) => \Carbon\Carbon::parse($h['tanggal'])->translatedFormat('d M'))->implode(', ') }}
                        @else
                            <span class="muted">Belum hadir</span>
                        @endif
                    </td>
                    @if($includeFinancial)
                        <td class="text-right"><strong>Rp {{ number_format($row['estimasi_upah'], 0, ',', '.') }}</strong></td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $includeFinancial ? 8 : 6 }}" class="text-center muted">Belum ada data petugas.</td>
                </tr>
            @endforelse
        </tbody>
        @if($rekap['rows']->isNotEmpty())
            <tfoot>
                <tr>
                    <td></td>
                    <td colspan="{{ $includeFinancial ? 3 : 2 }}">TOTAL KESELURUHAN</td>
                    <td class="text-center">{{ $rekap['grand_total_hok'] }} HOK</td>
                    <td class="text-center">{{ $rekap['grand_total_kegiatan'] }}</td>
                    <td></td>
                    @if($includeFinancial)
                        <td class="text-right">Rp {{ number_format($rekap['grand_total_upah'], 0, ',', '.') }}</td>
                    @endif
                </tr>
            </tfoot>
        @endif
    </table>

    <h2>2. Rincian Kegiatan Lapangan per Tanggal</h2>
    <table class="data">
        <thead>
            <tr>
                <th style="width: 72px;">Tanggal</th>
                <th style="width: 86px;">Jenis</th>
                <th style="width: 145px;">Penerima / Segmen &amp; Lokasi</th>
                <th style="width: 138px;">Tahapan Pekerjaan</th>
                <th style="width: 135px;">Petugas Hadir</th>
                <th style="width: 38px;" class="text-center">Foto</th>
                <th>Catatan / Panjang Pipa</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rekap['daily_activities'] as $act)
                <tr>
                    <td><strong>{{ \Carbon\Carbon::parse($act['tanggal'])->translatedFormat('d M Y') }}</strong></td>
                    <td>
                        <span class="badge {{ $act['is_sr'] ? 'badge-sr' : 'badge-pipa' }}">{{ $act['jenis'] }}</span>
                    </td>
                    <td>
                        <strong>{{ $act['target'] }}</strong>
                        @if($act['is_sr'] && $act['lokasi'] !== '-')
                            <div class="muted">{{ $act['lokasi'] }}</div>
                        @endif
                    </td>
                    <td>
                        @if(! empty($act['tahapan']))
                            @foreach($act['tahapan'] as $tahap)
                                <span class="badge badge-stage">{{ $tahap }}</span>
                            @endforeach
                        @else
                            <span class="muted">-</span>
                        @endif
                    </td>
                    <td>
                        <strong>{{ $act['petugas_count'] }} orang</strong>
                        @if(! empty($act['petugas_names']))
                            <div class="muted">{{ implode(', ', $act['petugas_names']) }}</div>
                        @endif
                    </td>
                    <td class="text-center">{{ $act['jumlah_foto'] }}</td>
                    <td>
                        @if($act['panjang_pipa_meter'] !== null)
                            <div><strong>Panjang Pipa: {{ number_format($act['panjang_pipa_meter'], 1, ',', '.') }} m</strong></div>
                        @endif
                        {{ $act['catatan'] ?: '-' }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center muted">Tidak ada kegiatan tercatat pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="note-box">
        <strong>Catatan Perhitungan HOK:</strong> Apabila seorang petugas mengikuti lebih dari satu pekerjaan pada tanggal yang sama, kehadiran pada tanggal tersebut tetap dihitung sebagai <strong>1 HOK</strong>. Dokumen ini dibuat langsung oleh sistem {{ $setting->nama_proyek }} dan sah sebagai lampiran laporan pertanggungjawaban.
    </div>

    <table class="sign-table">
        <tr>
            <td>
                <div>Mengetahui,</div>
                <div><strong>Kepala Desa {{ $setting->desa_default }}</strong></div>
                <div class="sign-space"></div>
                <div>( ........................................ )</div>
            </td>
            <td>
                <div>{{ $setting->desa_default }}, {{ $generatedAt->translatedFormat('d F Y') }}</div>
                <div><strong>Penanggung Jawab Lapangan HAMP</strong></div>
                <div class="sign-space"></div>
                <div>( ........................................ )</div>
            </td>
        </tr>
    </table>
</body>
</html>
