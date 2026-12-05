@extends('layouts.admin')

@section('title', 'Moderasi Log Absensi - Admin HAMP 2026')

@section('content')
<div class="stack">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
        <div>
            <h1 class="page-title">Moderasi &amp; Edit Log Absensi</h1>
            <p class="page-subtitle">Ekspor arsip ZIP terkelompok, edit kesalahan input tanpa hapus foto, atau hapus laporan/foto yang tidak sesuai.</p>
        </div>
        <div style="display:flex; gap:6px; flex-wrap:wrap;">
            <a href="{{ route('admin.ekspor-pekerjaan', ['scope' => 'semua']) }}"
               data-export-download
               data-export-title="Mengemas Arsip ZIP (Semua)..."
               data-export-desc="Menyusun laporan PDF, CSV, dan seluruh foto dokumentasi SR & Jalur Pipa."
               class="btn btn-primary btn-sm">Ekspor ZIP (Semua)</a>
            <a href="{{ route('admin.ekspor-pekerjaan', ['scope' => 'sr']) }}"
               data-export-download
               data-export-title="Mengemas Arsip ZIP Khusus SR..."
               data-export-desc="Mengelompokkan foto dan rekap pemasangan Sambungan Rumah ke dalam arsip ZIP."
               class="btn btn-tonal btn-sm">ZIP Khusus SR</a>
            <a href="{{ route('admin.ekspor-pekerjaan', ['scope' => 'pipa']) }}"
               data-export-download
               data-export-title="Mengemas Arsip ZIP Khusus Pipa..."
               data-export-desc="Mengelompokkan foto dan rekap pemasangan Jalur Pipa ke dalam arsip ZIP."
               class="btn btn-outlined btn-sm">ZIP Khusus Pipa</a>
        </div>
    </div>

    {{-- Pencarian & Filter Moderasi Admin --}}
    @if(($staleRunningCount ?? 0) > 0)
        <div class="alert alert-warning" style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
            <span>Ada <strong>{{ $staleRunningCount }} sesi pekerjaan hari sebelumnya</strong> yang masih berstatus Berjalan.</span>
            <form method="POST" action="{{ route('admin.absensi.close-stale') }}" onsubmit="return confirm('Tandai selesai semua sesi berjalan dari hari sebelumnya?')" style="margin:0;">
                @csrf
                <button type="submit" class="btn btn-primary btn-sm">Tutup Semua Sesi Lama ({{ $staleRunningCount }})</button>
            </form>
        </div>
    @endif

    <section class="card" style="padding:14px;">
        <form method="GET" action="{{ route('admin.absensi.index') }}" class="stack" style="gap:10px;">
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Cari penerima, lokasi, catatan, atau nama petugas..." style="flex:1; min-width:200px;">
                <select name="status_sesi" class="form-select" style="width:auto; min-width:165px;">
                    <option value="">Semua Status Sesi</option>
                    <option value="berjalan" @selected($statusSesi === 'berjalan')>Sedang Berjalan</option>
                    <option value="selesai_hari_ini" @selected($statusSesi === 'selesai_hari_ini')>Selesai Hari Ini</option>
                </select>
            </div>
            <div class="grid-2" style="align-items:end;">
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="m_start" style="font-size:12px;">Dari Tanggal</label>
                    <input id="m_start" type="date" name="start_date" value="{{ $startDate }}" class="form-control">
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label" for="m_end" style="font-size:12px;">Sampai Tanggal</label>
                    <input id="m_end" type="date" name="end_date" value="{{ $endDate }}" class="form-control">
                </div>
            </div>
            @if($jenis)
                <input type="hidden" name="jenis" value="{{ $jenis }}">
            @endif
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <button type="submit" class="btn btn-primary btn-sm">Terapkan Filter</button>
                @if($search || $startDate || $endDate || $jenis || $statusSesi)
                    <a href="{{ route('admin.absensi.index') }}" class="btn btn-outlined btn-sm">Reset</a>
                @endif
            </div>
        </form>

        <div class="chip-row" style="margin-top:10px;">
            <a href="{{ route('admin.absensi.index', array_filter(['q' => $search, 'start_date' => $startDate, 'end_date' => $endDate, 'status_sesi' => $statusSesi])) }}" class="chip {{ $jenis === '' ? 'is-active' : '' }}">Semua</a>
            <a href="{{ route('admin.absensi.index', array_filter(['jenis' => 'sr', 'q' => $search, 'start_date' => $startDate, 'end_date' => $endDate, 'status_sesi' => $statusSesi])) }}" class="chip {{ $jenis === 'sr' ? 'is-active' : '' }}">Pemasangan SR</a>
            <a href="{{ route('admin.absensi.index', array_filter(['jenis' => 'pipa', 'q' => $search, 'start_date' => $startDate, 'end_date' => $endDate, 'status_sesi' => $statusSesi])) }}" class="chip {{ $jenis === 'pipa' ? 'is-active' : '' }}">Jalur Pipa</a>
        </div>
    </section>

    @if($kegiatanList->isEmpty())
        <div class="empty-state">Tidak ada log absensi pekerjaan yang cocok dengan filter ini.</div>
    @else
        <div class="stack">
            @foreach($kegiatanList as $item)
                <article class="card" style="{{ $item->isBerjalan() ? 'border-color:var(--primary);' : '' }}">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px; flex-wrap:wrap;">
                        <div>
                            <div style="display:flex; flex-wrap:wrap; gap:6px;">
                                <span class="badge {{ $item->isSr() ? 'badge-primary' : 'badge-neutral' }}">{{ $item->jenisLabel() }}</span>
                                <span class="badge {{ $item->isBerjalan() ? 'badge-progres' : 'badge-selesai' }}">{{ $item->sesiLabel() }}</span>
                                @if($item->isPipa())
                                    @php($pipaStageCount = count($item->allTahap()))
                                    <span class="badge {{ $pipaStageCount >= 3 ? 'badge-selesai' : 'badge-primary' }}">{{ $pipaStageCount }}/3 Tahap Pipa</span>
                                @endif
                                @foreach($item->allTahap() as $th)
                                    <span class="badge badge-neutral">{{ $th }}</span>
                                @endforeach
                                @if($item->status_sr_hasil)
                                    <span class="badge badge-{{ $item->status_sr_hasil }}">SR: {{ ucfirst($item->status_sr_hasil) }}</span>
                                @endif
                            </div>
                            <h2 style="margin:6px 0 2px; font-size:16px;">
                                @if($item->penerimaBantuan)
                                    {{ $item->penerimaBantuan->no_urut_pdf ? '#' . $item->penerimaBantuan->no_urut_pdf . ' ' : '' }}{{ $item->penerimaBantuan->nama }}
                                @else
                                    Pemasangan Jalur Pipa {{ $item->panjang_pipa_meter ? '(' . number_format((float) $item->panjang_pipa_meter, 1, ',', '.') . ' m)' : '' }}
                                @endif
                            </h2>
                            <div class="muted" style="font-size:13px;">
                                {{ $item->tanggal->translatedFormat('d M Y') }} &middot; {{ $item->lokasi_titik ?: '-' }}
                                @if($item->recorded_by)
                                    &middot; <em>{{ $item->recorded_by }}</em>
                                @endif
                            </div>
                        </div>

                        <div style="display:flex; gap:6px; flex-wrap:wrap;">
                            <a href="{{ route('admin.absensi.edit', $item) }}" class="btn btn-tonal btn-sm">Edit Log</a>
                            <form method="POST" action="{{ route('admin.absensi.destroy', $item) }}" onsubmit="return confirm('Hapus seluruh log absensi ini beserta semua fotonya?')" style="margin:0;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-danger-tonal btn-sm">Hapus</button>
                            </form>
                        </div>
                    </div>

                    <p style="margin:10px 0; font-size:14px;">{{ $item->detail_kegiatan }}</p>

                    <div class="muted" style="font-size:12px; margin-bottom:10px;">
                        Petugas hadir ({{ $item->petugas->count() }}):
                        <strong>{{ $item->petugas->pluck('nama')->implode(', ') }}</strong>
                    </div>

                    @if($item->fotoKegiatan->isNotEmpty())
                        <div class="photo-grid">
                            @foreach($item->fotoKegiatan as $foto)
                                @php($capStage = $foto->tahap_pekerjaan ?: $item->tahap_pekerjaan)
                                <div class="photo-thumb-card">
                                    <img src="{{ $foto->url() }}" alt="Foto kegiatan" loading="lazy">
                                    @if($capStage)
                                        <span style="position:absolute; left:6px; bottom:6px; right:6px; background:rgba(15,23,42,0.82); color:#fff; font-size:10.5px; font-weight:700; padding:2px 5px; border-radius:6px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">{{ $capStage }}</span>
                                    @endif
                                    <form method="POST" action="{{ route('admin.foto.destroy', $foto) }}" onsubmit="return confirm('Hapus foto ini? Progres tahap akan otomatis dihitung ulang.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="photo-remove-btn" title="Hapus foto">&times;</button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </article>
            @endforeach
        </div>

        <div style="margin-top:12px;">
            {{ $kegiatanList->links() }}
        </div>
    @endif
</div>
@endsection
