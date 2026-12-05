<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Progres Pekerjaan SR &amp; Jalur Pipa - {{ $setting->nama_proyek }}</title>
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
            font-size: 12.2pt;
            font-weight: bold;
            color: #0b57d0;
            margin: 2px 0;
        }
        .kop-sub {
            font-size: 8.2pt;
            color: #3c4043;
            margin: 0;
        }
        .kop-meta {
            text-align: right;
            vertical-align: top;
            font-size: 7.7pt;
            color: #44474e;
            width: 225px;
        }
        .doc-tag {
            display: inline-block;
            background: #e6f4ea;
            color: #137333;
            border: 1px solid #b7dfbf;
            padding: 2px 7px;
            border-radius: 3px;
            font-weight: bold;
            font-size: 7.2pt;
            margin-bottom: 4px;
        }
        .section-heading {
            font-size: 10.2pt;
            font-weight: bold;
            color: #0842a0;
            border-left: 3.5px solid #0b57d0;
            padding: 3px 0 3px 8px;
            margin: 12px 0 8px;
            background: #f4f7fc;
        }
        .page-break {
            page-break-before: always;
        }
        .meta-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .meta-table td {
            padding: 5.5px 7px;
            background: #f4f7fc;
            border: 1px solid #d3e3fd;
            vertical-align: top;
            width: 16.66%;
        }
        .meta-label {
            font-size: 6.5pt;
            color: #44474e;
            text-transform: uppercase;
            font-weight: bold;
        }
        .meta-value {
            font-size: 10pt;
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
            font-size: 7.1pt;
        }
        table.data td {
            padding: 4.2px 4.5px;
            border: 1px solid #d8dee6;
            vertical-align: middle;
            font-size: 7.4pt;
        }
        table.data tbody tr:nth-child(even) {
            background: #f9fbfe;
        }
        table.data tfoot td {
            background: #edf2fa;
            font-weight: bold;
            border-top: 2px solid #0b57d0;
            font-size: 7.5pt;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .muted { color: #6c727a; font-size: 6.9pt; }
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
            font-size: 6.8pt;
            font-weight: bold;
        }
        .badge-selesai { background: #e6f4ea; color: #137333; }
        .badge-progres { background: #fef7e0; color: #b06000; }
        .badge-belum { background: #eef0f4; color: #5f6368; }
        .legend-box {
            padding: 5px 8px;
            background: #f8f9fa;
            border: 1px solid #dde1e7;
            font-size: 7.1pt;
            color: #44474e;
            margin-bottom: 10px;
            page-break-inside: avoid;
        }
        .gallery-group-header {
            background: #edf2fa;
            border: 1px solid #bfd3f2;
            padding: 5px 8px;
            margin: 10px 0 6px;
            page-break-after: avoid;
        }
        .gallery-group-title {
            font-size: 8.6pt;
            font-weight: bold;
            color: #0842a0;
        }
        .gallery-group-meta {
            font-size: 7.1pt;
            color: #44474e;
            margin-top: 1px;
        }
        table.photo-row-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 4px;
            margin-bottom: 4px;
            page-break-inside: avoid;
        }
        table.photo-row-table td {
            width: 33.33%;
            vertical-align: top;
            border: 1px solid #d8dee6;
            background: #ffffff;
            padding: 4px;
        }
        table.photo-row-table td.empty-slot {
            border: none;
            background: transparent;
        }
        .pdf-photo-img {
            width: 100%;
            max-height: 155px;
            object-fit: contain;
            display: block;
            margin: 0 auto 4px;
            background: #0f172a;
        }
        .pdf-photo-caption {
            font-size: 7pt;
            color: #191c20;
            text-align: center;
            line-height: 1.25;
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
    @php
        $totalFotoAll = ($summary['total_foto'] ?? 0) + ($pipaSummary['total_foto'] ?? 0);
    @endphp

    <div class="kop">
        <table class="kop-table">
            <tr>
                <td>
                    <div class="kop-org">{{ $setting->nama_proyek }}</div>
                    <div class="kop-title">LAPORAN PROGRES PEKERJAAN SR &amp; JALUR PIPA</div>
                    <p class="kop-sub">
                        Desa {{ $setting->desa_default }}, Kecamatan {{ $setting->kecamatan_default }}
                        @if($filterLabel)
                            &nbsp;&middot;&nbsp; <strong>{{ $filterLabel }}</strong>
                        @endif
                    </p>
                </td>
                <td class="kop-meta">
                    <div class="doc-tag">{{ $withPhotos ? 'PROGRES & DOKUMENTASI FOTO' : 'DOKUMEN PROGRES PROYEK' }}</div>
                    <div>Penerima SR: <strong>{{ $summary['total_rows'] }}</strong> &middot; Sesi Pipa: <strong>{{ $pipaSummary['total_sessions'] ?? 0 }}</strong></div>
                    <div>Dicetak: {{ $generatedAt->translatedFormat('d M Y, H:i') }} WIB</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta-table">
        <tr>
            <td>
                <div class="meta-label">Total Penerima SR</div>
                <div class="meta-value">{{ $summary['total_rows'] }}</div>
                <div class="muted">Titik Sambungan Rumah</div>
            </td>
            <td>
                <div class="meta-label">SR Selesai (100%)</div>
                <div class="meta-value" style="color:#137333;">{{ $summary['selesai'] }}</div>
                <div class="muted">Sudah Serah Terima</div>
            </td>
            <td>
                <div class="meta-label">SR Dalam Progres</div>
                <div class="meta-value" style="color:#b06000;">{{ $summary['progres'] }}</div>
                <div class="muted">Belum: {{ $summary['belum'] }} rumah</div>
            </td>
            <td>
                <div class="meta-label">Progres Tahap SR</div>
                <div class="meta-value">{{ $summary['avg_percent'] }}%</div>
                <div class="muted">{{ $summary['total_tahap_done'] }} / {{ $summary['total_tahap_target'] }} tahap</div>
            </td>
            <td>
                <div class="meta-label">Realisasi Jalur Pipa</div>
                <div class="meta-value" style="color:#00639b;">{{ number_format((float) ($pipaSummary['total_meter'] ?? 0), 1, ',', '.') }} m</div>
                <div class="muted">
                    @if(! empty($pipaSummary['target_meter']))
                        Target {{ number_format((float) $pipaSummary['target_meter'], 0, ',', '.') }} m ({{ $pipaSummary['percent'] ?? 0 }}%)
                    @else
                        {{ $pipaSummary['total_sessions'] ?? 0 }} sesi pekerjaan
                    @endif
                </div>
            </td>
            <td>
                <div class="meta-label">Total Dokumentasi</div>
                <div class="meta-value">{{ $totalFotoAll }} Foto</div>
                <div class="muted">SR: {{ $summary['total_foto'] }} &middot; Pipa: {{ $pipaSummary['total_foto'] ?? 0 }}</div>
            </td>
        </tr>
    </table>

    {{-- BAGIAN 1: MATRIKS PROGRES 6 TAHAPAN SR --}}
    <div class="section-heading">I. Matriks Progres 6 Tahapan Penerima Manfaat Sambungan Rumah (SR)</div>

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

    {{-- BAGIAN 2: REKAP PEKERJAAN PEMASANGAN JALUR PIPA --}}
    <div class="section-heading {{ $penerimaList->count() > 10 ? 'page-break' : '' }}">II. Rekap Pekerjaan Pemasangan Jalur Pipa</div>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 24px;" class="text-center">No</th>
                <th style="width: 72px;" class="text-center">Tanggal</th>
                <th style="width: 185px;">Segmen / Lokasi Jalur Pipa</th>
                <th style="width: 34px;" class="text-center">P1</th>
                <th style="width: 34px;" class="text-center">P2</th>
                <th style="width: 34px;" class="text-center">P3</th>
                <th style="width: 72px;" class="text-right">Panjang (m)</th>
                <th style="width: 38px;" class="text-center">Foto</th>
                <th>Catatan Lapangan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($pipaSessions as $idx => $sesi)
                @php
                    $stagesSet = array_flip($sesi->allTahap());
                    $cappedMap = $pipaSummary['capped_meters'] ?? [];
                    $meterDisplay = array_key_exists((int) $sesi->id, $cappedMap)
                        ? (float) $cappedMap[(int) $sesi->id]
                        : ($sesi->panjang_pipa_meter !== null ? (float) $sesi->panjang_pipa_meter : null);
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td class="text-center">{{ $sesi->tanggal ? $sesi->tanggal->translatedFormat('d M Y') : '-' }}</td>
                    <td><strong>{{ $sesi->lokasi_titik ?: 'Jalur Pipa Proyek' }}</strong></td>
                    @foreach($tahapPipa as $tp)
                        <td class="text-center">
                            @if(isset($stagesSet[$tp]))
                                <span class="chk-ok">&#10003;</span>
                            @else
                                <span class="chk-no">-</span>
                            @endif
                        </td>
                    @endforeach
                    <td class="text-right">
                        <strong>{{ $meterDisplay !== null ? number_format($meterDisplay, 1, ',', '.') . ' m' : '-' }}</strong>
                    </td>
                    <td class="text-center">{{ $sesi->fotoKegiatan->count() }}</td>
                    <td>{{ $sesi->detail_kegiatan ?: '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="text-center muted">Belum ada catatan pekerjaan pemasangan jalur pipa.</td>
                </tr>
            @endforelse
        </tbody>
        @if($pipaSessions->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="6">
                        TOTAL REALISASI JALUR PIPA ({{ $pipaSummary['total_sessions'] ?? 0 }} SESI)
                        @if(! empty($pipaSummary['target_meter']))
                            — TARGET {{ number_format((float) $pipaSummary['target_meter'], 0, ',', '.') }} M ({{ $pipaSummary['percent'] ?? 0 }}%)
                        @endif
                    </td>
                    <td class="text-right">{{ number_format((float) ($pipaSummary['total_meter'] ?? 0), 1, ',', '.') }} m</td>
                    <td class="text-center">{{ $pipaSummary['total_foto'] ?? 0 }}</td>
                    <td></td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="legend-box">
        <strong>Keterangan Kolom Tahapan Jalur Pipa:</strong>
        <strong>P1</strong> = Foto sebelum di gali &nbsp;|&nbsp;
        <strong>P2</strong> = Setelah galian dan pemasangan pipa &nbsp;|&nbsp;
        <strong>P3</strong> = Penimbunan pipa.
    </div>

    {{-- BAGIAN 3: LAMPIRAN DOKUMENTASI FOTO PEKERJAAN (GRID RAPI 3 FOTO PER BARIS) --}}
    @if($withPhotos && (count($pipaPhotoGroups) > 0 || count($srPhotoGroups) > 0))
        <div class="section-heading page-break">III. Lampiran Dokumentasi Foto Pekerjaan</div>

        @if(count($pipaPhotoGroups) > 0)
            <div style="font-weight:bold; font-size:9pt; color:#0b57d0; margin:6px 0 4px;">A. Dokumentasi Pemasangan Jalur Pipa ({{ count($pipaPhotoGroups) }} sesi berfoto)</div>
            @foreach($pipaPhotoGroups as $group)
                <div class="gallery-group-header">
                    <div class="gallery-group-title">{{ $group['title'] }}</div>
                    <div class="gallery-group-meta">{{ $group['meta'] }}</div>
                </div>
                @foreach(array_chunk($group['photos'], 3) as $rowPhotos)
                    <table class="photo-row-table">
                        <tr>
                            @foreach($rowPhotos as $photoCard)
                                <td>
                                    <img src="{{ $photoCard['data_uri'] }}" alt="{{ $photoCard['stage'] }}" class="pdf-photo-img">
                                    <div class="pdf-photo-caption">
                                        <strong>{{ $photoCard['stage'] }}</strong><br>
                                        <span class="muted">{{ $photoCard['date'] }}</span>
                                    </div>
                                </td>
                            @endforeach
                            @for($pad = count($rowPhotos); $pad < 3; $pad++)
                                <td class="empty-slot"></td>
                            @endfor
                        </tr>
                    </table>
                @endforeach
            @endforeach
        @endif

        @if(count($srPhotoGroups) > 0)
            <div style="font-weight:bold; font-size:9pt; color:#0b57d0; margin:{{ count($pipaPhotoGroups) > 0 ? '14px' : '6px' }} 0 4px;">B. Dokumentasi Pemasangan Sambungan Rumah / SR ({{ count($srPhotoGroups) }} penerima berfoto)</div>
            @foreach($srPhotoGroups as $group)
                <div class="gallery-group-header">
                    <div class="gallery-group-title">{{ $group['title'] }}</div>
                    <div class="gallery-group-meta">{{ $group['meta'] }}</div>
                </div>
                @foreach(array_chunk($group['photos'], 3) as $rowPhotos)
                    <table class="photo-row-table">
                        <tr>
                            @foreach($rowPhotos as $photoCard)
                                <td>
                                    <img src="{{ $photoCard['data_uri'] }}" alt="{{ $photoCard['stage'] }}" class="pdf-photo-img">
                                    <div class="pdf-photo-caption">
                                        <strong>{{ $photoCard['stage'] }}</strong><br>
                                        <span class="muted">{{ $photoCard['date'] }}</span>
                                    </div>
                                </td>
                            @endforeach
                            @for($pad = count($rowPhotos); $pad < 3; $pad++)
                                <td class="empty-slot"></td>
                            @endfor
                        </tr>
                    </table>
                @endforeach
            @endforeach
        @endif
    @endif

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
