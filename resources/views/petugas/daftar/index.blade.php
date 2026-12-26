@extends('layouts.app')

@section('title', 'Daftar Pekerjaan & Penerima Manfaat - HAMP 2026')

@section('content')
<div class="stack">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
        <div>
            <h1 class="page-title" style="margin:0;">Data Pekerjaan &amp; Penerima</h1>
            <p class="page-subtitle">Pantau daftar penerima manfaat dan riwayat dokumentasi pekerjaan dalam satu menu.</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button" data-open-auditor-share class="btn btn-tonal btn-sm">Bagikan Auditor</button>
            <a href="{{ route('petugas.absensi.create') }}" class="btn btn-primary btn-sm">+ Input Absen</a>
        </div>
    </div>

    {{-- Segmented Tabs: Penerima Manfaat vs Riwayat Pekerjaan --}}
    <div class="segmented-tabs" role="tablist">
        <a href="{{ route('petugas.daftar', ['tab' => 'penerima', 'q' => $search]) }}"
           class="segmented-tab {{ $tab === 'penerima' ? 'is-active' : '' }}" role="tab" aria-selected="{{ $tab === 'penerima' ? 'true' : 'false' }}">
            Penerima ({{ $counts['semua'] }})
        </a>
        <a href="{{ route('petugas.daftar', ['tab' => 'pekerjaan', 'q' => $search]) }}"
           class="segmented-tab {{ $tab === 'pekerjaan' ? 'is-active' : '' }}" role="tab" aria-selected="{{ $tab === 'pekerjaan' ? 'true' : 'false' }}">
            Pekerjaan ({{ $counts['pekerjaan'] }})
        </a>
    </div>

    {{-- Pencarian & Filter --}}
    <section class="card" style="padding:14px;">
        <form method="GET" action="{{ route('petugas.daftar') }}" style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
            <input type="hidden" name="tab" value="{{ $tab }}">
            @if($tab === 'penerima' && $status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            @if($tab === 'pekerjaan' && $jenis)
                <input type="hidden" name="jenis" value="{{ $jenis }}">
            @endif
            @if($tab === 'pekerjaan' && $periode && !($tanggal ?? ''))
                <input type="hidden" name="periode" value="{{ $periode }}">
            @endif
            <input type="search" name="q" value="{{ $search }}" enterkeyhint="search" class="form-control" placeholder="{{ $tab === 'penerima' ? 'Cari nama penerima manfaat...' : 'Cari nama penerima, lokasi, atau kegiatan...' }}" style="flex:1; min-width:190px;">
            @if($tab === 'pekerjaan')
                <input type="date" name="tanggal" value="{{ $tanggal ?? '' }}" aria-label="Filter tanggal pekerjaan" class="form-control" style="width:auto; min-width:148px;">
            @endif
            <button type="submit" class="btn btn-primary btn-sm">Cari</button>
            @if($search || $status || $jenis || $periode || ($tanggal ?? ''))
                <a href="{{ route('petugas.daftar', ['tab' => $tab]) }}" class="btn btn-outlined btn-sm">Reset</a>
            @endif
        </form>

        @if($tab === 'penerima')
            <div class="chip-row">
                <a href="{{ route('petugas.daftar', ['tab' => 'penerima', 'q' => $search]) }}" class="chip {{ $status === '' ? 'is-active' : '' }}">Semua ({{ $counts['semua'] }})</a>
                <a href="{{ route('petugas.daftar', ['tab' => 'penerima', 'q' => $search, 'status' => 'belum']) }}" class="chip {{ $status === 'belum' ? 'is-active' : '' }}">Belum ({{ $counts['belum'] }})</a>
                <a href="{{ route('petugas.daftar', ['tab' => 'penerima', 'q' => $search, 'status' => 'progres']) }}" class="chip {{ $status === 'progres' ? 'is-active' : '' }}">Progres ({{ $counts['progres'] }})</a>
                <a href="{{ route('petugas.daftar', ['tab' => 'penerima', 'q' => $search, 'status' => 'selesai']) }}" class="chip {{ $status === 'selesai' ? 'is-active' : '' }}">Selesai ({{ $counts['selesai'] }})</a>
            </div>
        @else
            <div class="chip-row">
                <a href="{{ route('petugas.daftar', array_filter(['tab' => 'pekerjaan', 'q' => $search])) }}" class="chip {{ $jenis === '' && $periode === '' && ($tanggal ?? '') === '' ? 'is-active' : '' }}">Semua</a>
                <a href="{{ route('petugas.daftar', array_filter(['tab' => 'pekerjaan', 'q' => $search, 'periode' => 'hari_ini', 'jenis' => $jenis])) }}" class="chip {{ $periode === 'hari_ini' && !($tanggal ?? '') ? 'is-active' : '' }}">Hari Ini ({{ $todaySummary['total_sesi'] }})</a>
                <a href="{{ route('petugas.daftar', array_filter(['tab' => 'pekerjaan', 'q' => $search, 'jenis' => 'sr', 'periode' => $periode, 'tanggal' => $tanggal ?? ''])) }}" class="chip {{ $jenis === 'sr' ? 'is-active' : '' }}">Pemasangan SR</a>
                <a href="{{ route('petugas.daftar', array_filter(['tab' => 'pekerjaan', 'q' => $search, 'jenis' => 'pipa', 'periode' => $periode, 'tanggal' => $tanggal ?? ''])) }}" class="chip {{ $jenis === 'pipa' ? 'is-active' : '' }}">Jalur Pipa</a>
            </div>
        @endif
    </section>

    @if($tab === 'pekerjaan')
        {{-- Ringkasan Kerja Hari Ini (Self-Check Petugas) --}}
        <section class="card-tonal" style="border:1px solid #bfd3f2;">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:6px;">
                <strong style="font-size:14px; color:var(--primary);">Ringkasan Kerja Hari Ini ({{ now()->translatedFormat('d M Y') }})</strong>
                @if($todaySummary['berjalan'] > 0)
                    <span class="badge badge-progres">{{ $todaySummary['berjalan'] }} sedang berjalan</span>
                @elseif($todaySummary['total_sesi'] > 0)
                    <span class="badge badge-selesai">Semua selesai hari ini</span>
                @endif
            </div>
            <div style="font-size:13px; display:flex; flex-wrap:wrap; gap:10px;">
                <span>Sesi: <strong>{{ $todaySummary['total_sesi'] }}</strong> (SR: {{ $todaySummary['sr_count'] }})</span>
                <span>Pipa: <strong>{{ number_format($todaySummary['pipa_meter'], 1, ',', '.') }} m</strong></span>
                <span>Foto: <strong>{{ $todaySummary['foto_count'] }}</strong></span>
            </div>
            @if(! empty($todaySummary['petugas_names']))
                <div class="muted" style="font-size:12px; margin-top:4px;">
                    Tercatat hadir hari ini ({{ count($todaySummary['petugas_names']) }}): <strong>{{ implode(', ', $todaySummary['petugas_names']) }}</strong>
                </div>
            @else
                <div class="muted" style="font-size:12px; margin-top:4px;">Belum ada laporan pekerjaan masuk hari ini.</div>
            @endif
        </section>
    @endif

    {{-- KONTEN TAB 1: LIST PENERIMA MANFAAT --}}
    @if($tab === 'penerima')
        @if($penerimaList->isEmpty())
            <div class="empty-state">Tidak ada penerima manfaat yang cocok dengan filter saat ini.</div>
        @else
            <div class="stack">
                @foreach($penerimaList as $p)
                    @php
                        $prog = $p->srProgress();
                    @endphp
                    <a href="{{ route('petugas.penerima.show', $p) }}" class="card" style="display:block; color:inherit;">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px;">
                            <div style="min-width:0;">
                                <div style="font-weight:700; font-size:15px;">
                                    @if($p->no_urut_pdf)
                                        <span class="muted">#{{ $p->no_urut_pdf }}</span>
                                    @endif
                                    {{ $p->nama }}
                                </div>
                                <div class="muted" style="font-size:13px;">
                                    {{ $p->fullLokasi() }}
                                </div>
                                <div class="muted" style="font-size:12px; margin-top:2px;">
                                    ID: {{ $p->maskedIdCpm() }}
                                    @if($p->absensi_kegiatan_count > 0)
                                        &middot; <strong>{{ $p->absensi_kegiatan_count }} laporan</strong>
                                    @endif
                                </div>
                            </div>
                            <span class="badge badge-{{ $p->status }}" style="flex-shrink:0;">{{ $p->statusLabel() }}</span>
                        </div>
                        <div style="margin-top:10px;">
                            <div style="display:flex; justify-content:space-between; align-items:center; font-size:12px; margin-bottom:4px;">
                                <span class="muted">Progres Tahapan SR ({{ $prog['completed_count'] }}/{{ $prog['total'] }})</span>
                                <strong style="color:{{ $prog['percent'] >= 100 ? 'var(--tertiary)' : 'var(--primary)' }};">{{ $prog['percent'] }}%</strong>
                            </div>
                            <div class="progress-track" style="height:7px;">
                                <div class="progress-fill {{ $prog['percent'] >= 100 ? 'is-success' : '' }}" style="width: {{ $prog['percent'] }}%;"></div>
                            </div>
                            @if($prog['completed_count'] > 0 && $prog['completed_count'] < $prog['total'])
                                @php
                                    $missingTahap = array_values(array_diff(\App\Models\AbsensiKegiatan::TAHAP_SR, $prog['completed']));
                                @endphp
                                <div class="muted" style="font-size:11.5px; margin-top:5px;">
                                    Belum difoto: <strong>{{ implode(', ', $missingTahap) }}</strong>
                                </div>
                            @endif
                        </div>
                    </a>
                @endforeach
            </div>

            <div style="margin-top:12px;">
                {{ $penerimaList->links() }}
            </div>
        @endif
    @else
        {{-- KONTEN TAB 2: DAFTAR PEKERJAAN --}}
        @if($pekerjaanList->isEmpty())
            <div class="empty-state">
                <div style="font-weight:700; margin-bottom:4px;">Belum ada laporan pekerjaan</div>
                <p class="muted" style="margin:0 0 12px; font-size:14px;">Mulai catat absensi dan unggah foto dokumentasi lapangan.</p>
                <a href="{{ route('petugas.absensi.create') }}" class="btn btn-primary btn-sm">Input Absensi Sekarang</a>
            </div>
        @else
            @php
                $groupedWork = $pekerjaanList->getCollection()->groupBy(fn ($item) => $item->tanggal->toDateString());
            @endphp
            <div class="stack" style="gap:12px;">
                @foreach($groupedWork as $dateKey => $dayItems)
                    @php
                        $dayTotal = $dailyTotalsByDate[$dateKey] ?? null;
                        $daySr = $dayTotal ? $dayTotal['sr'] : $dayItems->where('jenis_pekerjaan', \App\Models\AbsensiKegiatan::JENIS_SR)->count();
                        $dayPipa = $dayTotal ? $dayTotal['pipa'] : $dayItems->where('jenis_pekerjaan', \App\Models\AbsensiKegiatan::JENIS_PIPA)->count();
                        $dayFoto = $dayTotal ? $dayTotal['foto'] : $dayItems->sum(fn ($x) => $x->fotoKegiatan->count());
                        $isSplitAcrossPages = $dayTotal && $dayTotal['total'] > $dayItems->count();
                        $dayTitle = \Carbon\Carbon::parse($dateKey)->translatedFormat('l, d M Y');
                    @endphp
                    <details class="card-tonal" open style="padding:12px;">
                        <summary style="cursor:pointer; list-style:none; display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; font-weight:800; font-size:14px;">
                            <span>
                                {{ $dayTitle }}
                                @if($isSplitAcrossPages)
                                    <span class="muted" style="font-size:11px; font-weight:500;">({{ $dayItems->count() }} dari {{ $dayTotal['total'] }} di halaman ini)</span>
                                @endif
                            </span>
                            <span style="display:flex; gap:5px; flex-wrap:wrap; font-weight:700;">
                                @if($daySr > 0)
                                    <span class="badge badge-primary">{{ $daySr }} SR</span>
                                @endif
                                @if($dayPipa > 0)
                                    <span class="badge badge-neutral">{{ $dayPipa }} Pipa</span>
                                @endif
                                <span class="badge badge-selesai">{{ $dayFoto }} Foto</span>
                            </span>
                        </summary>

                        <div class="stack" style="gap:10px; margin-top:10px;">
                            @foreach($dayItems as $k)
                                @php
                                    $srProg = $k->penerima_bantuan_id ? ($srProgressMap[(int) $k->penerima_bantuan_id] ?? null) : null;
                                @endphp
                                <article class="card" style="{{ $k->isBerjalan() ? 'border-color:var(--primary);' : '' }}">
                                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; flex-wrap:wrap;">
                                        <div style="display:flex; flex-wrap:wrap; gap:6px;">
                                            <span class="badge {{ $k->isSr() ? 'badge-primary' : 'badge-neutral' }}">{{ $k->jenisLabel() }}</span>
                                            <span class="badge {{ $k->isBerjalan() ? 'badge-progres' : 'badge-selesai' }}">{{ $k->sesiLabel() }}</span>
                                            @if($srProg)
                                                <span class="badge {{ $srProg['percent'] >= 100 ? 'badge-selesai' : 'badge-progres' }}">SR {{ $srProg['completed_count'] }}/{{ $srProg['total'] }} ({{ $srProg['percent'] }}%)</span>
                                            @endif
                                            @if($k->isPipa())
                                                @php
                                                    $pipaStageCount = count($k->allTahap());
                                                @endphp
                                                <span class="badge {{ $pipaStageCount >= 3 ? 'badge-selesai' : 'badge-primary' }}">{{ $pipaStageCount }}/3 Tahap Pipa</span>
                                            @endif
                                            @foreach($k->allTahap() as $th)
                                                <span class="badge badge-neutral">{{ $th }}</span>
                                            @endforeach
                                            @if($k->status_sr_hasil)
                                                <span class="badge badge-{{ $k->status_sr_hasil }}">SR: {{ ucfirst($k->status_sr_hasil) }}</span>
                                            @endif
                                        </div>
                                        <span class="muted" style="font-size:12px; font-weight:600;">{{ $k->tanggal->translatedFormat('d M Y') }}</span>
                                    </div>

                                    <h2 style="margin:8px 0 2px; font-size:16px;">
                                        @if($k->penerimaBantuan)
                                            <a href="{{ route('petugas.penerima.show', $k->penerimaBantuan) }}" style="color:var(--on-surface);">
                                                {{ $k->penerimaBantuan->nama }}
                                            </a>
                                        @else
                                            Pemasangan Jalur Pipa {{ $k->panjang_pipa_meter ? '(' . number_format((float) $k->panjang_pipa_meter, 1, ',', '.') . ' meter)' : '' }}
                                        @endif
                                    </h2>

                                    @if($k->lokasi_titik)
                                        <div class="muted" style="font-size:13px;">Lokasi: {{ $k->lokasi_titik }}</div>
                                    @endif

                                    <p style="margin:8px 0; font-size:14px;">{{ $k->detail_kegiatan }}</p>

                                    <div class="muted" style="font-size:12px; margin-bottom:10px;">
                                        Petugas hadir ({{ $k->petugas->count() }}):
                                        <strong>{{ $k->petugas->pluck('nama')->implode(', ') }}</strong>
                                    </div>

                                    @if($k->fotoKegiatan->isNotEmpty())
                                        <div class="photo-grid">
                                            @foreach($k->fotoKegiatan as $foto)
                                                @php
                                                    $capStage = $foto->tahap_pekerjaan ?: $k->tahap_pekerjaan;
                                                    $capText = ($k->penerimaBantuan?->nama ?? $k->jenisLabel())
                                                        . ($capStage ? ' - ' . $capStage : '')
                                                        . ' (' . $k->tanggal->translatedFormat('d M Y') . ')';
                                                @endphp
                                                <button type="button" class="photo-thumb-card" style="padding:0; border:none; cursor:pointer;" data-lightbox-src="{{ $foto->url() }}" data-lightbox-caption="{{ $capText }}">
                                                    <img src="{{ $foto->url() }}" alt="Foto dokumentasi" loading="lazy">
                                                    @if($capStage)
                                                        <span style="position:absolute; left:6px; bottom:6px; right:6px; background:rgba(15,23,42,0.82); color:#fff; font-size:11px; font-weight:700; padding:3px 6px; border-radius:6px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $capStage }}</span>
                                                    @endif
                                                </button>
                                            @endforeach
                                        </div>
                                    @else
                                        <div class="muted" style="font-size:12px;">Tidak ada foto dilampirkan.</div>
                                    @endif

                                    {{-- Tombol Aksi Resume / Tandai Selesai Hari Ini (Proteksi Lintas Hari agar HOK Hari Ini Tidak Hilang) --}}
                                    @if($k->isBerjalan() && $k->isToday())
                                        <div style="margin-top:12px; padding-top:10px; border-top:1px solid var(--surface-container-high); display:flex; gap:8px; flex-wrap:wrap;">
                                            <a href="{{ route('petugas.absensi.resume', $k) }}" class="btn btn-primary btn-sm" style="flex:1;">+ Lanjutkan Foto</a>
                                            <form method="POST" action="{{ route('petugas.absensi.selesai', $k) }}" onsubmit="return confirm('Tandai pekerjaan ini Selesai untuk Hari Ini?')" style="margin:0; flex:1;">
                                                @csrf
                                                <button type="submit" class="btn btn-success btn-sm btn-full">Selesai Hari Ini</button>
                                            </form>
                                        </div>
                                    @elseif($k->isBerjalan())
                                        <div style="margin-top:12px; padding-top:10px; border-top:1px solid var(--surface-container-high);">
                                            <div class="muted" style="font-size:12px; margin-bottom:8px;">
                                                Sesi tanggal <strong>{{ $k->tanggal->translatedFormat('d M Y') }}</strong> belum ditutup. Tutup sesi lama ini &amp; buat sesi baru bila melanjutkan pekerjaan hari ini agar HOK hari ini ikut terhitung.
                                            </div>
                                            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                                                <form method="POST" action="{{ route('petugas.absensi.selesai', $k) }}" style="margin:0; flex:1;">
                                                    @csrf
                                                    <button type="submit" class="btn btn-success btn-sm btn-full">Tandai Selesai</button>
                                                </form>
                                                <a href="{{ route('petugas.absensi.create', $k->penerima_bantuan_id ? ['penerima_id' => $k->penerima_bantuan_id] : []) }}" class="btn btn-primary btn-sm" style="flex:1;">Mulai Sesi Hari Ini</a>
                                            </div>
                                        </div>
                                    @elseif($k->isToday())
                                        <div style="margin-top:10px; padding-top:8px; border-top:1px solid var(--surface-container-high); display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                                            <span class="muted" style="font-size:12px;">
                                                Ditutup hari ini{{ $k->selesai_at ? ' pukul ' . $k->selesai_at->format('H:i') . ' WIB' : '' }}
                                            </span>
                                            <form method="POST" action="{{ route('petugas.absensi.reopen', $k) }}" style="margin:0;">
                                                @csrf
                                                <button type="submit" class="btn btn-outlined btn-sm" style="min-height:36px; font-size:12px;">Buka Kembali / Tambah Foto</button>
                                            </form>
                                        </div>
                                    @endif
                                </article>
                            @endforeach
                        </div>
                    </details>
                @endforeach
            </div>

            <div style="margin-top:12px;">
                {{ $pekerjaanList->links() }}
            </div>
        @endif
    @endif
</div>

@include('components.auditor-share-modal')
@endsection
