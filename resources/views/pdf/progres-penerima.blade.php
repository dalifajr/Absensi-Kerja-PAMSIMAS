<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Progres Penerima Manfaat SR - {{ $setting->nama_proyek }}</title>
    <style>
        @page {
            margin: 13mm 12mm 17mm 12mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 8pt;
            color: #191c20;
            line-height: 1.35;
            margin: 0;
        }
        .kop {
            border-bottom: 3px double #0b57d0;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .kop-table {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-org {
            font-size: 8pt;
            font-weight: bold;
            color: #44474e;
            letter-spacing: 0.4px;
            text-transform: uppercase;
        }
        .kop-title {
            font-size: 12.5pt;
            font-weight: bold;
            color: #0b57d0;
            margin: 2px 0;
        }
        .kop-sub {
            font-size: 8.3pt;
            color: #3c4043;
            margin: 0;
        }
        .kop-meta {
            text-align: right;
            vertical-align: top;
            font-size: 7.8pt;
            color: #44474e;
            width: 220px;
        }
        .doc-tag {
            display: inline-block;
            background: #e6f4ea;
            color: #137333;
            border: 1px solid #b7dfbf;
            padding: 2px 7px;
            border-radius: 3px;
            font-weight: bold;
            font-size: 7.3pt;
            margin-bottom: 4px;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .meta-table td {
            padding: 5.5px 8px;
            background: #f4f7fc;
            border: 1px solid #d3e3fd;
            vertical-align: top;
            width: 20%;
        }
        .meta-label {
            font-size: 6.8pt;
            color: #44474e;
            text-transform: uppercase;
            font-weight: bold;
        }
        .meta-value {
            font-size: 10.5pt;
            font-weight: bold;
            color: #0b57d0;
            margin-top: 2px;
        }
        table.data {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 8px;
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
            padding: 5px 4.5px;
            border: 1px solid #bfd3f2;
            font-size: 7.2pt;
        }
        table.data td {
            padding: 4.2px 4.5px;
            border: 1px solid #d8dee6;
            vertical-align: middle;
            font-size: 7.5pt;
        }
        table.data tbody tr:nth-child(even) {
            background: #f9fbfe;
        }
        table.data tfoot td {
            background: #edf2fa;
            font-weight: bold;
            border-top: 2px solid #0b57d0;
            font-size: 7.6pt;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .muted { color: #6c727a; font-size: 7pt; }
        .chk-ok {
            color: #137333;
            font-weight: bold;
            font-size: 9.5pt;
        }
        .chk-no {
            color: #b8bec7;
        }
        .badge {
            display: inline-block;
            padding: 1.5px 5px;
            border-radius: 3px;
            font-size: 6.9pt;
            font-weight: bold;
        }
        .badge-selesai { background: #e6f4ea; color: #137333; }
        .badge-progres { background: #fef7e0; color: #b06000; }
        .badge-belum { background: #eef0f4; color: #5f6368; }
        .legend-box {
            padding: 5px 8px;
            background: #f8f9fa;
            border: 1px solid #dde1e7;
            font-size: 7.2pt;
            color: #44474e;
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        .sign-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 14px;
            page-break-inside: avoid;
        }
        .sign-table td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 0 24px;
            font-size: 8.2pt;
        }
        .sign-space {
            height: 44px;
        }
    </style>
</head>
<body>
    <div class="kop">
        <table class="kop-table">
            <tr>
                <td>
                    <div class="kop-org">{{ $setting->nama_proyek }}</div>
                    <div class="kop-title">LAPORAN REALISASI &amp; MATRIKS PROGRES PENERIMA MANFAAT SR</div>
                    <p class="kop-sub">
                        Desa {{ $setting->desa_default }}, Kecamatan {{ $setting->kecamatan_default }}
                        @if($filterLabel)
                            &nbsp;&middot;&nbsp; <strong>Filter: {{ $filterLabel }}</strong>
                        @endif
                    </p>
                </td>
                <td class="kop-meta">
                    <div class="doc-tag">DOKUMEN PROGRES SR</div>
                    <div>Total Data: <strong>{{ $summary['total_rows'] }} Penerima</strong></div>
                    <div>Dicetak: {{ $generatedAt->translatedFormat('d M Y, H:i') }} WIB</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta-table">
        <tr>
            <td>
                <div class="meta-label">Total Penerima</div>
                <div class="meta-value">{{ $summary['total_rows'] }}</div>
                <div class="muted">Titik Sambungan Rumah</div>
            </td>
            <td>
                <div class="meta-label">SR Selesai (100%)</div>
                <div class="meta-value" style="color:#137333;">{{ $summary['selesai'] }}</div>
                <div class="muted">Sudah Serah Terima</div>
            </td>
            <td>
                <div class="meta-label">Dalam Progres</div>
                <div class="meta-value" style="color:#b06000;">{{ $summary['progres'] }}</div>
                <div class="muted">Sedang dikerjakan</div>
            </td>
            <td>
                <div class="meta-label">Belum Dimulai</div>
                <div class="meta-value" style="color:#5f6368;">{{ $summary['belum'] }}</div>
                <div class="muted">Menunggu pengerjaan</div>
            </td>
            <td>
                <div class="meta-label">Rata-rata Progres Tahap</div>
                <div class="meta-value">{{ $summary['avg_percent'] }}%</div>
                <div class="muted">{{ $summary['total_tahap_done'] }} / {{ $summary['total_tahap_target'] }} tahap &middot; {{ $summary['total_foto'] }} foto</div>
            </td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 22px;" class="text-center">No</th>
                <th style="width: 30px;" class="text-center">No.PDF</th>
                <th style="width: 82px;">ID CPM</th>
                <th style="width: 138px;">Nama Penerima Manfaat</th>
                <th style="width: 112px;">Lokasi Titik</th>
                <th style="width: 30px;" class="text-center">T1</th>
                <th style="width: 30px;" class="text-center">T2</th>
                <th style="width: 30px;" class="text-center">T3</th>
                <th style="width: 30px;" class="text-center">T4</th>
                <th style="width: 30px;" class="text-center">T5</th>
                <th style="width: 30px;" class="text-center">T6</th>
                <th style="width: 44px;" class="text-center">Progres</th>
                <th style="width: 58px;" class="text-center">Status</th>
                <th style="width: 64px;" class="text-center">Tgl Selesai</th>
                <th style="width: 32px;" class="text-center">Foto</th>
            </tr>
        </thead>
        <tbody>
            @forelse($penerimaList as $i => $item)
                @php
                    $prog = $item->srProgress();
                    $completedSet = array_flip($prog['completed']);
                    $fotoCount = $item->absensiKegiatan->sum(fn ($k) => $k->fotoKegiatan->count());
                @endphp
                <tr>
                    <td class="text-center">{{ $i + 1 }}</td>
                    <td class="text-center">{{ $item->no_urut_pdf ?? '-' }}</td>
                    <td>{{ $item->id_cpm ?: '-' }}</td>
                    <td><strong>{{ $item->nama }}</strong></td>
                    <td>{{ $item->lokasi_titik ?: ($item->desa ?: '-') }}</td>
                    @foreach($tahapSr as $tahap)
                        <td class="text-center">
                            @if(isset($completedSet[$tahap]))
                                <span class="chk-ok">&#10003;</span>
                            @else
                                <span class="chk-no">-</span>
                            @endif
                        </td>
                    @endforeach
                    <td class="text-center"><strong>{{ $prog['percent'] }}%</strong></td>
                    <td class="text-center">
                        <span class="badge badge-{{ $item->status }}">{{ $item->statusLabel() }}</span>
                    </td>
                    <td class="text-center">{{ $item->tanggal_selesai ? $item->tanggal_selesai->format('d/m/Y') : '-' }}</td>
                    <td class="text-center">{{ $fotoCount }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="15" class="text-center muted">Tidak ada data penerima manfaat untuk filter ini.</td>
                </tr>
            @endforelse
        </tbody>
        @if($penerimaList->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="5">TOTAL / RINGKASAN ({{ $summary['total_rows'] }} PENERIMA)</td>
                    @foreach($tahapSr as $tahap)
                        <td class="text-center">{{ $summary['stage_counts'][$tahap] ?? 0 }}</td>
                    @endforeach
                    <td class="text-center">{{ $summary['avg_percent'] }}%</td>
                    <td class="text-center">{{ $summary['selesai'] }} Tuntas</td>
                    <td class="text-center">-</td>
                    <td class="text-center">{{ $summary['total_foto'] }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="legend-box">
        <strong>Keterangan Kolom Tahapan SR:</strong>
        <strong>T1</strong> = Titik nol &nbsp;|&nbsp;
        <strong>T2</strong> = Pemasangan klem seadel &nbsp;|&nbsp;
        <strong>T3</strong> = Penggalian pipa SR &nbsp;|&nbsp;
        <strong>T4</strong> = Pemasangan rangkaian SR &nbsp;|&nbsp;
        <strong>T5</strong> = Pengecoran &nbsp;|&nbsp;
        <strong>T6</strong> = Serah Terima.
        Tanda <strong style="color:#137333;">&#10003;</strong> berarti tahapan telah terdokumentasi foto lapangan.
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
