@extends('layouts.auditor')

@section('title', ($view === 'pekerjaan' ? 'Pekerjaan & Foto - ' : 'Dashboard Auditor - ') . $setting->nama_proyek)

@section('content')
<div class="stack">
    @if($view === 'dashboard')
        {{-- ==================== MENU 1: DASHBOARD AUDITOR ==================== --}}
        <section class="card" style="border-color:#bfd3f2; background:var(--surface-container-lowest);">
            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px; flex-wrap:wrap;">
                <div style="min-width:0; flex:1;">
                    <h1 class="page-title" style="margin:0;">{{ $shareLink->label ?: 'Laporan Dokumentasi Pekerjaan' }}</h1>
                    <p class="page-subtitle" style="margin-top:4px;">
                        {{ $setting->nama_proyek }} &middot; Desa {{ $setting->desa_default }}, Kec. {{ $setting->kecamatan_default }}
                    </p>
                </div>
                <a href="{{ route('auditor.pdf-sr', ['token' => $shareLink->token]) }}"
                   data-export-download
                   data-export-title="Menyiapkan PDF Laporan Progres..."
                   data-export-desc="Menyusun matriks SR, rekap jalur pipa, dan lampiran foto dokumentasi."
                   class="btn btn-primary btn-sm"
                   style="flex-shrink:0;">
                    Download PDF Progres
                </a>
            </div>
        </section>

        {{-- Ringkasan Progres Sambungan Rumah (SR) --}}
        <section class="card">
            <div style="display:flex; justify-content:space-between; align-items:baseline; gap:8px; margin-bottom:4px;">
                <h2 class="section-title" style="margin:0;">Realisasi Sambungan Rumah (SR)</h2>
                <span style="font-size:1.25rem; font-weight:800; color:var(--primary);">{{ $summary['persen_sr'] }}%</span>
            </div>
            <div class="muted" style="font-size:12px; margin-bottom:8px;">
                Progres tahapan SR: <strong>{{ $summary['total_tahap_sr_tercapai'] }} / {{ $summary['target_tahap_sr'] }}</strong> tahap
                ({{ $summary['sr_selesai'] }} rumah sudah Serah Terima)
            </div>
            <div class="progress-track" role="progressbar" aria-valuenow="{{ $summary['persen_sr'] }}" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-fill {{ $summary['persen_sr'] >= 100 ? 'is-success' : '' }}" style="width: {{ $summary['persen_sr'] }}%;"></div>
            </div>
            <div class="grid-stats" style="margin-top:12px;">
                <div class="card-tonal">
                    <div class="stat-label">Target SR</div>
                    <div class="stat-value">{{ $summary['target_sr'] }}</div>
                    <div class="muted" style="font-size:12px;">{{ $summary['total_penerima'] }} penerima terdata</div>
                </div>
                <div class="card-tonal" style="background:var(--tertiary-container);">
                    <div class="stat-label" style="color:var(--on-tertiary-container);">SR Selesai</div>
                    <div class="stat-value" style="color:var(--on-tertiary-container);">{{ $summary['sr_selesai'] }}</div>
                    <div style="font-size:12px; color:var(--on-tertiary-container);">Titik tuntas</div>
                </div>
                <div class="card-tonal" style="background:var(--warning-container);">
                    <div class="stat-label" style="color:var(--on-warning-container);">Dalam Progres</div>
                    <div class="stat-value" style="color:var(--on-warning-container);">{{ $summary['sr_progres'] }}</div>
                    <div style="font-size:12px; color:var(--on-warning-container);">Sedang dikerjakan</div>
                </div>
                <div class="card-tonal">
                    <div class="stat-label">Belum Dimulai</div>
                    <div class="stat-value">{{ $summary['sr_belum'] }}</div>
                    <div class="muted" style="font-size:12px;">Menunggu pengerjaan</div>
                </div>
            </div>
        </section>

        {{-- Ringkasan Pemasangan Jalur Pipa & Dokumentasi --}}
        <div class="grid-2">
            <section class="card">
                <div style="display:flex; justify-content:space-between; align-items:baseline; gap:8px; margin-bottom:8px;">
                    <h2 class="section-title" style="margin:0;">Pemasangan Jalur Pipa</h2>
                    @if($summary['persen_pipa'] !== null)
                        <span style="font-weight:800; color:var(--secondary);">{{ $summary['persen_pipa'] }}%</span>
                    @endif
                </div>
                @if($summary['persen_pipa'] !== null)
                    <div class="progress-track" style="margin-bottom:12px;">
                        <div class="progress-fill" style="width: {{ $summary['persen_pipa'] }}%; background: var(--secondary);"></div>
                    </div>
                @endif
                <div class="grid-stats" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                    <div class="card-tonal">
                        <div class="stat-label">Pipa Terpasang</div>
                        <div class="stat-value" style="font-size:1.3rem;">{{ number_format($summary['pipa_meter'], 1, ',', '.') }} m</div>
                        @if($summary['target_pipa_meter'])
                            <div class="muted" style="font-size:12px;">Target {{ number_format($summary['target_pipa_meter'], 0, ',', '.') }} m</div>
                        @endif
                    </div>
                    <div class="card-tonal">
                        <div class="stat-label">Sesi Pipa</div>
                        <div class="stat-value" style="font-size:1.3rem;">{{ $summary['pipa_sesi'] }}</div>
                        <div class="muted" style="font-size:12px;">Dokumentasi pipa</div>
                    </div>
                </div>
            </section>

            <section class="card">
                <h2 class="section-title">Ringkasan Dokumentasi</h2>
                <div class="grid-stats" style="grid-template-columns: repeat(2, minmax(0, 1fr)); margin-bottom:12px;">
                    <div class="card-tonal">
                        <div class="stat-label">Total Laporan</div>
                        <div class="stat-value" style="font-size:1.35rem;">{{ $summary['total_kegiatan'] }}</div>
                        <div class="muted" style="font-size:12px;">Catatan pekerjaan</div>
                    </div>
                    <div class="card-tonal">
                        <div class="stat-label">Total Foto</div>
                        <div class="stat-value" style="font-size:1.35rem;">{{ $summary['total_foto'] }}</div>
                        <div class="muted" style="font-size:12px;">Bukti lapangan</div>
                    </div>
                </div>
                <a href="{{ route('auditor.report', ['token' => $shareLink->token, 'view' => 'pekerjaan']) }}" class="btn btn-tonal btn-full btn-sm">
                    Lihat Daftar Penerima &amp; Foto Pekerjaan &rarr;
                </a>
            </section>
        </div>

    @else
        {{-- ==================== MENU 2: PEKERJAAN & DOKUMENTASI ==================== --}}
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
            <div style="min-width:0; flex:1;">
                <h1 class="page-title" style="margin:0;">Pekerjaan &amp; Dokumentasi</h1>
                <p class="page-subtitle" style="margin-top:2px;">Daftar penerima SR dan bukti foto lapangan.</p>
            </div>
            <a href="{{ route('auditor.pdf-sr', ['token' => $shareLink->token]) }}"
               data-export-download
               data-export-title="Menyiapkan PDF Laporan Progres..."
               data-export-desc="Menyusun matriks SR, rekap jalur pipa, dan lampiran foto dokumentasi."
               class="btn btn-primary btn-sm"
               style="flex-shrink:0;">
                Download PDF
            </a>
        </div>

        {{-- Sub-Tab Konten: Penerima SR vs Dokumentasi Pekerjaan --}}
        <div class="segmented-tabs" role="tablist">
            <a href="{{ route('auditor.report', ['token' => $shareLink->token, 'view' => 'pekerjaan', 'tab' => 'penerima', 'q' => $search]) }}"
               class="segmented-tab {{ $tab === 'penerima' ? 'is-active' : '' }}" role="tab">
                Penerima SR ({{ $summary['total_penerima'] }})
            </a>
            <a href="{{ route('auditor.report', ['token' => $shareLink->token, 'view' => 'pekerjaan', 'tab' => 'pekerjaan', 'q' => $search]) }}"
               class="segmented-tab {{ $tab === 'pekerjaan' ? 'is-active' : '' }}" role="tab">
                Foto Pekerjaan ({{ $summary['total_kegiatan'] }})
            </a>
        </div>

        {{-- Pencarian & Filter --}}
        <section class="card" style="padding:14px;">
            <form method="GET" action="{{ route('auditor.report', ['token' => $shareLink->token]) }}" style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
                <input type="hidden" name="view" value="pekerjaan">
                <input type="hidden" name="tab" value="{{ $tab }}">
                @if($tab === 'penerima' && $status)
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                @if($tab === 'pekerjaan' && $jenis)
                    <input type="hidden" name="jenis" value="{{ $jenis }}">
                @endif
                <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="{{ $tab === 'penerima' ? 'Cari nama penerima manfaat...' : 'Cari penerima, lokasi, atau kegiatan...' }}" style="flex:1; min-width:170px;">
                @if($tab === 'pekerjaan')
                    <input type="date" name="tanggal" value="{{ $tanggal ?? '' }}" aria-label="Filter tanggal pekerjaan" class="form-control" style="width:auto; min-width:148px;">
                @endif
                <button type="submit" class="btn btn-primary btn-sm">Cari</button>
                @if($search || $status || $jenis || ($tanggal ?? ''))
                    <a href="{{ route('auditor.report', ['token' => $shareLink->token, 'view' => 'pekerjaan', 'tab' => $tab]) }}" class="btn btn-outlined btn-sm">Reset</a>
                @endif
            </form>

            @if($tab === 'penerima')
                <div class="chip-row">
                    <a href="{{ route('auditor.report', ['token' => $shareLink->token, 'view' => 'pekerjaan', 'tab' => 'penerima', 'q' => $search]) }}" class="chip {{ $status === '' ? 'is-active' : '' }}">Semua ({{ $summary['total_penerima'] }})</a>
                    <a href="{{ route('auditor.report', ['token' => $shareLink->token, 'view' => 'pekerjaan', 'tab' => 'penerima', 'q' => $search, 'status' => 'selesai']) }}" class="chip {{ $status === 'selesai' ? 'is-active' : '' }}">Selesai ({{ $summary['sr_selesai'] }})</a>
                    <a href="{{ route('auditor.report', ['token' => $shareLink->token, 'view' => 'pekerjaan', 'tab' => 'penerima', 'q' => $search, 'status' => 'progres']) }}" class="chip {{ $status === 'progres' ? 'is-active' : '' }}">Progres ({{ $summary['sr_progres'] }})</a>
                    <a href="{{ route('auditor.report', ['token' => $shareLink->token, 'view' => 'pekerjaan', 'tab' => 'penerima', 'q' => $search, 'status' => 'belum']) }}" class="chip {{ $status === 'belum' ? 'is-active' : '' }}">Belum ({{ $summary['sr_belum'] }})</a>
                </div>
            @else
                <div class="chip-row">
                    <a href="{{ route('auditor.report', array_filter(['token' => $shareLink->token, 'view' => 'pekerjaan', 'tab' => 'pekerjaan', 'q' => $search, 'tanggal' => $tanggal ?? ''])) }}" class="chip {{ $jenis === '' ? 'is-active' : '' }}">Semua Pekerjaan</a>
                    <a href="{{ route('auditor.report', array_filter(['token' => $shareLink->token, 'view' => 'pekerjaan', 'tab' => 'pekerjaan', 'q' => $search, 'tanggal' => $tanggal ?? '', 'jenis' => 'sr'])) }}" class="chip {{ $jenis === 'sr' ? 'is-active' : '' }}">Pemasangan SR</a>
                    <a href="{{ route('auditor.report', array_filter(['token' => $shareLink->token, 'view' => 'pekerjaan', 'tab' => 'pekerjaan', 'q' => $search, 'tanggal' => $tanggal ?? '', 'jenis' => 'pipa'])) }}" class="chip {{ $jenis === 'pipa' ? 'is-active' : '' }}">Jalur Pipa</a>
                </div>
            @endif
        </section>

        {{-- SUB-TAB 1: Daftar Penerima SR --}}
        @if($tab === 'penerima')
            @if($penerimaList->isEmpty())
                <div class="empty-state">Tidak ada data penerima manfaat yang cocok dengan filter ini.</div>
            @else
                <div class="stack" style="gap:10px;">
                    @foreach($penerimaList as $p)
                        @php
                            $prog = $p->srProgress();
                        @endphp
                        <a href="{{ route('auditor.penerima.show', ['token' => $shareLink->token, 'penerima' => $p->id]) }}" class="card" style="display:block; text-decoration:none; color:inherit;">
                            <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                                <div style="min-width:0; flex:1;">
                                    <div style="font-weight:800; font-size:15px;">
                                        {{ $p->no_urut_pdf ? '#' . $p->no_urut_pdf . ' ' : '' }}{{ $p->nama }}
                                    </div>
                                    <div class="muted" style="font-size:12px; margin-top:2px;">
                                        ID CPM: {{ $p->maskedIdCpm() }} &middot; {{ $p->lokasi_titik ?: ('Desa ' . $p->desa) }}
                                    </div>
                                </div>
                                <span class="badge badge-{{ $p->status }}" style="flex-shrink:0;">{{ $p->statusLabel() }}</span>
                            </div>
                            <div style="margin-top:10px;">
                                <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                                    <span class="muted">Progres Dokumentasi SR</span>
                                    <strong>{{ $prog['percent'] }}% ({{ $prog['completed_count'] }}/{{ $prog['total'] }} tahap)</strong>
                                </div>
                                <div class="progress-track">
                                    <div class="progress-fill {{ $prog['percent'] >= 100 ? 'is-success' : '' }}" style="width: {{ $prog['percent'] }}%;"></div>
                                </div>
                            </div>
                        </a>
                    @endforeach
                </div>

                @if($penerimaList->hasPages())
                    <div class="pagination-bar">
                        @if($penerimaList->onFirstPage())
                            <span class="btn btn-outlined btn-sm" style="opacity:0.45;">&larr; Sebelumnya</span>
                        @else
                            <a href="{{ $penerimaList->previousPageUrl() }}" class="btn btn-outlined btn-sm">&larr; Sebelumnya</a>
                        @endif
                        <span class="muted" style="font-size:13px;">Hal. <strong>{{ $penerimaList->currentPage() }}</strong> / {{ $penerimaList->lastPage() }}</span>
                        @if($penerimaList->hasMorePages())
                            <a href="{{ $penerimaList->nextPageUrl() }}" class="btn btn-primary btn-sm">Berikutnya &rarr;</a>
                        @else
                            <span class="btn btn-outlined btn-sm" style="opacity:0.45;">Berikutnya &rarr;</span>
                        @endif
                    </div>
                @endif
            @endif

        {{-- SUB-TAB 2: Dokumentasi Pekerjaan (TANPA Data Petugas/Absensi/HOK) --}}
        @else
            @if($pekerjaanList->isEmpty())
                <div class="empty-state">Belum ada dokumentasi pekerjaan yang sesuai dengan filter ini.</div>
            @else
                @php
                    $groupedByDate = $pekerjaanList->getCollection()->groupBy(fn ($item) => $item->tanggal->toDateString());
                @endphp
                <div class="stack" style="gap:12px;">
                    @foreach($groupedByDate as $dateKey => $dayItems)
                        @php
                            $dayTotal = $dailyTotalsByDate[$dateKey] ?? null;
                            $daySrCount = $dayTotal ? $dayTotal['sr'] : $dayItems->where('jenis_pekerjaan', \App\Models\AbsensiKegiatan::JENIS_SR)->count();
                            $dayPipaCount = $dayTotal ? $dayTotal['pipa'] : $dayItems->where('jenis_pekerjaan', \App\Models\AbsensiKegiatan::JENIS_PIPA)->count();
                            $dayFotoCount = $dayTotal ? $dayTotal['foto'] : $dayItems->sum(fn ($x) => $x->fotoKegiatan->count());
                            $isSplitAcrossPages = $dayTotal && $dayTotal['total'] > $dayItems->count();
                            $dateHeading = \Carbon\Carbon::parse($dateKey)->translatedFormat('l, d M Y');
                        @endphp
                        <details class="card-tonal" open style="padding:12px;">
                            <summary style="cursor:pointer; list-style:none; display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; font-weight:800; font-size:14px;">
                                <span>
                                    {{ $dateHeading }}
                                    @if($isSplitAcrossPages)
                                        <span class="muted" style="font-size:11px; font-weight:500;">({{ $dayItems->count() }} dari {{ $dayTotal['total'] }} di halaman ini)</span>
                                    @endif
                                </span>
                                <span style="display:flex; gap:5px; flex-wrap:wrap; font-weight:700;">
                                    @if($daySrCount > 0)
                                        <span class="badge badge-primary">{{ $daySrCount }} SR</span>
                                    @endif
                                    @if($dayPipaCount > 0)
                                        <span class="badge badge-neutral">{{ $dayPipaCount }} Pipa</span>
                                    @endif
                                    <span class="badge badge-selesai">{{ $dayFotoCount }} Foto</span>
                                </span>
                            </summary>

                            <div class="stack" style="gap:10px; margin-top:10px;">
                                @foreach($dayItems as $keg)
                                    @php
                                        $displayMeter = null;
                                        if ($keg->isPipa() && $keg->panjang_pipa_meter !== null) {
                                            $displayMeter = $shareLink->include_excess_pipa
                                                ? (float) $keg->panjang_pipa_meter
                                                : (float) ($pipeCappedMeters[$keg->id] ?? $keg->panjang_pipa_meter);
                                        }
                                        $srProg = $keg->penerima_bantuan_id
                                            ? ($srProgressByPenerimaId[(int) $keg->penerima_bantuan_id] ?? null)
                                            : null;
                                    @endphp
                                    <article class="card">
                                        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px; flex-wrap:wrap;">
                                            <div style="min-width:0; flex:1;">
                                                <span class="badge {{ $keg->isSr() ? 'badge-primary' : 'badge-neutral' }}">{{ $keg->jenisLabel() }}</span>
                                                @if($srProg)
                                                    <span class="badge {{ $srProg['percent'] >= 100 ? 'badge-selesai' : 'badge-progres' }}">SR {{ $srProg['completed_count'] }}/{{ $srProg['total'] }} ({{ $srProg['percent'] }}%)</span>
                                                @endif
                                                @if($keg->penerimaBantuan)
                                                    <div style="margin-top:5px;">
                                                        <a href="{{ route('auditor.penerima.show', ['token' => $shareLink->token, 'penerima' => $keg->penerimaBantuan->id]) }}" style="font-weight:800; font-size:15px;">
                                                            {{ $keg->penerimaBantuan->no_urut_pdf ? '#' . $keg->penerimaBantuan->no_urut_pdf . ' ' : '' }}{{ $keg->penerimaBantuan->nama }}
                                                        </a>
                                                    </div>
                                                @elseif($displayMeter !== null)
                                                    <strong style="margin-left:6px;">{{ number_format($displayMeter, 1, ',', '.') }} m</strong>
                                                @endif
                                            </div>
                                            <span class="muted" style="font-size:12px; font-weight:700; flex-shrink:0;">{{ $keg->tanggal->translatedFormat('d M Y') }}</span>
                                        </div>

                                        @if($keg->lokasi_titik)
                                            <div class="muted" style="font-size:13px; margin-top:6px;">Lokasi: {{ $keg->lokasi_titik }}</div>
                                        @endif

                                        @if(count($keg->allTahap()) > 0)
                                            <div style="display:flex; flex-wrap:wrap; gap:5px; margin-top:8px;">
                                                @foreach($keg->allTahap() as $t)
                                                    <span class="badge badge-selesai">{{ $t }}</span>
                                                @endforeach
                                            </div>
                                        @endif

                                        @if($keg->detail_kegiatan)
                                            <p style="margin:8px 0 0; font-size:14px;">{{ $keg->detail_kegiatan }}</p>
                                        @endif

                                        @if($keg->fotoKegiatan->isNotEmpty())
                                            <div class="photo-grid" style="margin-top:10px;">
                                                @foreach($keg->fotoKegiatan as $foto)
                                                    @php
                                                        $fotoUrl = route('auditor.foto.show', ['token' => $shareLink->token, 'foto' => $foto->id]);
                                                        $cap = ($foto->tahap_pekerjaan ? $foto->tahap_pekerjaan . ' — ' : '')
                                                            . ($keg->penerimaBantuan?->nama ?? ($keg->lokasi_titik ?: $keg->jenisLabel()))
                                                            . ' (' . $keg->tanggal->translatedFormat('d M Y') . ')';
                                                    @endphp
                                                    <button type="button" class="photo-thumb-card" style="padding:0; border:none; cursor:pointer;" data-lightbox-src="{{ $fotoUrl }}" data-lightbox-caption="{{ $cap }}">
                                                        <img src="{{ $fotoUrl }}" alt="Dokumentasi {{ $foto->tahap_pekerjaan }}" loading="lazy">
                                                        @if($foto->tahap_pekerjaan)
                                                            <span class="photo-size-badge">{{ $foto->tahap_pekerjaan }}</span>
                                                        @endif
                                                    </button>
                                                @endforeach
                                            </div>
                                        @endif
                                    </article>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </div>

                @if($pekerjaanList->hasPages())
                    <div class="pagination-bar">
                        @if($pekerjaanList->onFirstPage())
                            <span class="btn btn-outlined btn-sm" style="opacity:0.45;">&larr; Sebelumnya</span>
                        @else
                            <a href="{{ $pekerjaanList->previousPageUrl() }}" class="btn btn-outlined btn-sm">&larr; Sebelumnya</a>
                        @endif
                        <span class="muted" style="font-size:13px;">Hal. <strong>{{ $pekerjaanList->currentPage() }}</strong> / {{ $pekerjaanList->lastPage() }}</span>
                        @if($pekerjaanList->hasMorePages())
                            <a href="{{ $pekerjaanList->nextPageUrl() }}" class="btn btn-primary btn-sm">Berikutnya &rarr;</a>
                        @else
                            <span class="btn btn-outlined btn-sm" style="opacity:0.45;">Berikutnya &rarr;</span>
                        @endif
                    </div>
                @endif
            @endif
        @endif
    @endif
</div>
@endsection
