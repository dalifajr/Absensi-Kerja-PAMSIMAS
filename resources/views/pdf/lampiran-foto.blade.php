<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Lampiran Dokumentasi Foto - {{ $setting->nama_proyek }}</title>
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
            border-bottom: 2.5px double #0b57d0;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }
        .kop-org {
            font-size: 7.5pt;
            font-weight: bold;
            color: #44474e;
            letter-spacing: 0.4px;
            text-transform: uppercase;
        }
        .kop-title {
            font-size: 11.5pt;
            font-weight: bold;
            color: #0b57d0;
            margin: 2px 0;
        }
        .kop-sub {
            font-size: 7.8pt;
            color: #3c4043;
            margin: 0;
        }
        .section-heading {
            font-size: 9.8pt;
            font-weight: bold;
            color: #0842a0;
            border-left: 3.5px solid #0b57d0;
            padding: 3px 0 3px 8px;
            margin: 10px 0 6px;
            background: #f4f7fc;
            page-break-after: avoid;
        }
        .gallery-group-header {
            background: #edf2fa;
            border: 1px solid #bfd3f2;
            padding: 5px 8px;
            margin: 9px 0 5px;
            page-break-after: avoid;
        }
        .gallery-group-title {
            font-size: 8.6pt;
            font-weight: bold;
            color: #0842a0;
        }
        .gallery-group-meta {
            font-size: 7.2pt;
            color: #44474e;
            margin-top: 1px;
        }
        table.photo-row-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 7px 5px;
            margin: 0 -7px 4px;
            page-break-inside: avoid;
        }
        table.photo-row-table td {
            width: 50%;
            vertical-align: top;
            border: 1px solid #d8dee6;
            background: #ffffff;
            padding: 6px;
            text-align: center;
        }
        table.photo-row-table td.empty-slot {
            border: none;
            background: transparent;
        }
        .photo-frame {
            text-align: center;
            background: #f8fafc;
            padding: 3px;
            margin-bottom: 5px;
        }
        .pdf-photo-img {
            display: block;
            margin: 0 auto;
        }
        .pdf-photo-caption {
            font-size: 7.4pt;
            color: #191c20;
            text-align: center;
            line-height: 1.3;
        }
        .muted {
            color: #6c727a;
            font-size: 6.9pt;
        }
        .page-break {
            page-break-before: always;
        }
    </style>
</head>
<body>
    <div class="kop">
        <div class="kop-org">{{ $setting->nama_proyek }}</div>
        <div class="kop-title">III. LAMPIRAN DOKUMENTASI FOTO PEKERJAAN</div>
        <p class="kop-sub">
            Desa {{ $setting->desa_default }}, Kecamatan {{ $setting->kecamatan_default }}
            @if($filterLabel)
                &nbsp;&middot;&nbsp; <strong>{{ $filterLabel }}</strong>
            @endif
            &nbsp;&middot;&nbsp; Dicetak: {{ $generatedAt->translatedFormat('d M Y, H:i') }} WIB
        </p>
    </div>

    @if(count($pipaPhotoGroups) > 0)
        <div class="section-heading">A. Dokumentasi Pemasangan Jalur Pipa ({{ count($pipaPhotoGroups) }} sesi berfoto)</div>
        @foreach($pipaPhotoGroups as $group)
            <div class="gallery-group-header">
                <div class="gallery-group-title">{{ $group['title'] }}</div>
                <div class="gallery-group-meta">{{ $group['meta'] }}</div>
            </div>
            @foreach(array_chunk($group['photos'], 2) as $rowPhotos)
                <table class="photo-row-table">
                    <tr>
                        @foreach($rowPhotos as $photoCard)
                            <td>
                                <div class="photo-frame">
                                    <img src="{{ $photoCard['data_uri'] }}"
                                         alt="{{ $photoCard['stage'] }}"
                                         class="pdf-photo-img"
                                         style="width: {{ $photoCard['w_pt'] }}pt; height: {{ $photoCard['h_pt'] }}pt;">
                                </div>
                                <div class="pdf-photo-caption">
                                    <strong>{{ $photoCard['stage'] }}</strong><br>
                                    <span class="muted">{{ $photoCard['date'] }}</span>
                                </div>
                            </td>
                        @endforeach
                        @if(count($rowPhotos) < 2)
                            <td class="empty-slot"></td>
                        @endif
                    </tr>
                </table>
            @endforeach
        @endforeach
    @endif

    @if(count($srPhotoGroups) > 0)
        <div class="section-heading {{ count($pipaPhotoGroups) > 0 ? 'page-break' : '' }}">B. Dokumentasi Pemasangan Sambungan Rumah / SR ({{ count($srPhotoGroups) }} penerima berfoto)</div>
        @foreach($srPhotoGroups as $group)
            <div class="gallery-group-header">
                <div class="gallery-group-title">{{ $group['title'] }}</div>
                <div class="gallery-group-meta">{{ $group['meta'] }}</div>
            </div>
            @foreach(array_chunk($group['photos'], 2) as $rowPhotos)
                <table class="photo-row-table">
                    <tr>
                        @foreach($rowPhotos as $photoCard)
                            <td>
                                <div class="photo-frame">
                                    <img src="{{ $photoCard['data_uri'] }}"
                                         alt="{{ $photoCard['stage'] }}"
                                         class="pdf-photo-img"
                                         style="width: {{ $photoCard['w_pt'] }}pt; height: {{ $photoCard['h_pt'] }}pt;">
                                </div>
                                <div class="pdf-photo-caption">
                                    <strong>{{ $photoCard['stage'] }}</strong><br>
                                    <span class="muted">{{ $photoCard['date'] }}</span>
                                </div>
                            </td>
                        @endforeach
                        @if(count($rowPhotos) < 2)
                            <td class="empty-slot"></td>
                        @endif
                    </tr>
                </table>
            @endforeach
        @endforeach
    @endif
</body>
</html>
