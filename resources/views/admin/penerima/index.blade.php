@extends('layouts.admin')

@section('title', 'Penerima Manfaat - Admin HAMP 2026')

@section('content')
<div class="stack">
    <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px;">
        <div>
            <h1 class="page-title">Penerima Manfaat HAMP</h1>
            <p class="page-subtitle">Total {{ $counts['semua'] }} penerima aktif ({{ $counts['selesai'] }} selesai, {{ $counts['progres'] }} progres, {{ $counts['belum'] }} belum).</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="{{ route('admin.penerima.pdf', array_filter(['q' => $search, 'status' => $status])) }}"
               data-export-download
               data-export-title="Menyiapkan PDF Progres SR & Pipa..."
               data-export-desc="Menyusun matriks SR, rekap jalur pipa, dan lampiran foto dokumentasi."
               class="btn btn-primary btn-sm">Download PDF</a>
            <a href="{{ route('admin.penerima.pdf', array_filter(['q' => $search, 'status' => $status, 'mode' => 'preview'])) }}" target="_blank" rel="noopener" class="btn btn-outlined btn-sm">Pratinjau PDF</a>
            <a href="{{ route('admin.penerima.export', array_filter(['q' => $search, 'status' => $status])) }}"
               data-export-download
               data-export-title="Menyiapkan File CSV (Excel)..."
               data-export-desc="Mengekspor data progres penerima manfaat SR ke format spreadsheet CSV."
               class="btn btn-tonal btn-sm">Export CSV (Excel)</a>
            <a href="{{ route('admin.penerima.import') }}" class="btn btn-outlined btn-sm">Import PDF</a>
        </div>
    </div>

    @if(count($duplicateNames) > 0)
        <div class="alert alert-warning">
            Terdeteksi nama penerima yang muncul lebih dari satu kali:
            <strong>{{ implode(', ', array_map('ucwords', $duplicateNames)) }}</strong>.
            Periksa nomor urut &amp; ID CPM di bawah, hapus jika memang duplikat.
        </div>
    @endif

    {{-- Form Tambah Penerima Satuan --}}
    <details class="card">
        <summary style="list-style:none; cursor:pointer; display:flex; justify-content:space-between; align-items:center; min-height:44px; font-weight:700;">
            <span>+ Tambah Penerima Manfaat Manual</span>
            <span class="badge badge-primary">Buka Form</span>
        </summary>
        <form method="POST" action="{{ route('admin.penerima.store') }}" style="margin-top:14px;">
            @csrf
            <div class="grid-2">
                <div class="form-group">
                    <label class="form-label">Nama CPM</label>
                    <input type="text" name="nama" class="form-control" required>
                </div>
                <div class="form-group">
                    <label class="form-label">ID CPM / NIK (Opsional)</label>
                    <input type="text" name="id_cpm" inputmode="numeric" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">No. Urut PDF (Opsional)</label>
                    <input type="number" name="no_urut_pdf" inputmode="numeric" min="1" class="form-control">
                </div>
                <div class="form-group">
                    <label class="form-label">Lokasi Titik (Dusun / RT / Patokan)</label>
                    <input type="text" name="lokasi_titik" class="form-control" placeholder="Contoh: Dusun II RT 03">
                </div>
                <div class="form-group">
                    <label class="form-label">Desa / Kelurahan</label>
                    <input type="text" name="desa" class="form-control" value="{{ $setting->desa_default }}">
                </div>
                <div class="form-group">
                    <label class="form-label">Kecamatan</label>
                    <input type="text" name="kecamatan" class="form-control" value="{{ $setting->kecamatan_default }}">
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Tambah Penerima</button>
        </form>
    </details>

    {{-- Pencarian & Filter Status --}}
    <section class="card">
        <form method="GET" action="{{ route('admin.penerima.index') }}" style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:12px;">
            <input type="search" name="q" value="{{ $search }}" enterkeyhint="search" class="form-control" placeholder="Cari nama, ID CPM, lokasi, atau nomor..." style="flex:1; min-width:200px;">
            @if($status)
                <input type="hidden" name="status" value="{{ $status }}">
            @endif
            <button type="submit" class="btn btn-primary btn-sm">Cari</button>
            @if($search || $status)
                <a href="{{ route('admin.penerima.index') }}" class="btn btn-outlined btn-sm">Reset</a>
            @endif
        </form>

        <div class="chip-row">
            <a href="{{ route('admin.penerima.index', ['q' => $search]) }}" class="chip {{ $status === '' ? 'is-active' : '' }}">Semua ({{ $counts['semua'] }})</a>
            <a href="{{ route('admin.penerima.index', ['q' => $search, 'status' => 'belum']) }}" class="chip {{ $status === 'belum' ? 'is-active' : '' }}">Belum ({{ $counts['belum'] }})</a>
            <a href="{{ route('admin.penerima.index', ['q' => $search, 'status' => 'progres']) }}" class="chip {{ $status === 'progres' ? 'is-active' : '' }}">Progres ({{ $counts['progres'] }})</a>
            <a href="{{ route('admin.penerima.index', ['q' => $search, 'status' => 'selesai']) }}" class="chip {{ $status === 'selesai' ? 'is-active' : '' }}">Selesai ({{ $counts['selesai'] }})</a>
        </div>
    </section>

    {{-- Daftar Penerima (Mobile-Friendly Accordion Cards) --}}
    @if($penerimaList->isEmpty())
        <div class="empty-state">Tidak ada penerima manfaat yang cocok dengan pencarian Anda.</div>
    @else
        <div class="stack">
            @foreach($penerimaList as $item)
                @php($isDup = in_array(mb_strtolower(trim($item->nama)), $duplicateNames, true))
                @php($prog = $item->srProgress())
                <details class="card" style="padding:14px;">
                    <summary style="list-style:none; cursor:pointer; display:flex; justify-content:space-between; align-items:flex-start; gap:10px;">
                        <div style="min-width:0; flex:1;">
                            <div style="font-weight:700; font-size:15px;">
                                @if($item->no_urut_pdf)
                                    <span class="muted">#{{ $item->no_urut_pdf }}</span>
                                @endif
                                {{ $item->nama }}
                            </div>
                            <div class="muted" style="font-size:13px; word-break:break-word;">
                                ID: {{ $item->id_cpm ?: '-' }} &middot; {{ $item->fullLokasi() }}
                            </div>
                            <div style="margin-top:6px; display:flex; flex-wrap:wrap; gap:6px;">
                                <span class="badge badge-{{ $item->status }}">{{ $item->statusLabel() }}</span>
                                <span class="badge badge-primary">{{ $prog['percent'] }}% ({{ $prog['completed_count'] }}/{{ $prog['total'] }})</span>
                                @if($isDup)
                                    <span class="badge badge-danger">Potensi Duplikat</span>
                                @endif
                                @if($item->absensi_kegiatan_count > 0)
                                    <span class="badge badge-neutral">{{ $item->absensi_kegiatan_count }} laporan</span>
                                @endif
                            </div>
                        </div>
                        <span class="badge badge-neutral" style="flex-shrink:0;">Edit</span>
                    </summary>

                    <div style="margin-top:14px; padding-top:14px; border-top:1px solid var(--surface-container-high);">
                        <form method="POST" action="{{ route('admin.penerima.update', $item) }}">
                            @csrf
                            @method('PUT')
                            <div class="grid-2">
                                <div class="form-group">
                                    <label class="form-label">Nama CPM</label>
                                    <input type="text" name="nama" class="form-control" value="{{ $item->nama }}" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">ID CPM</label>
                                    <input type="text" name="id_cpm" class="form-control" value="{{ $item->id_cpm }}">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">No. Urut PDF</label>
                                    <input type="number" name="no_urut_pdf" class="form-control" value="{{ $item->no_urut_pdf }}">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Status Pemasangan SR</label>
                                    <select name="status" class="form-select">
                                        <option value="belum" @selected($item->status === 'belum')>Belum Dikerjakan</option>
                                        <option value="progres" @selected($item->status === 'progres')>Dalam Progres</option>
                                        <option value="selesai" @selected($item->status === 'selesai')>Selesai</option>
                                    </select>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Lokasi Titik (Dusun / RT / Patokan)</label>
                                    <input type="text" name="lokasi_titik" class="form-control" value="{{ $item->lokasi_titik }}" placeholder="Akan tampil pada watermark foto">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Desa / Kelurahan</label>
                                    <input type="text" name="desa" class="form-control" value="{{ $item->desa }}" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Kecamatan</label>
                                    <input type="text" name="kecamatan" class="form-control" value="{{ $item->kecamatan }}" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Catatan</label>
                                    <input type="text" name="catatan" class="form-control" value="{{ $item->catatan }}">
                                </div>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                        </form>

                        <form method="POST" action="{{ route('admin.penerima.destroy', $item) }}" onsubmit="return confirm('Hapus penerima {{ addslashes($item->nama) }}?')" style="margin-top:10px;">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger-tonal btn-sm">Hapus Penerima</button>
                        </form>
                    </div>
                </details>
            @endforeach
        </div>

        <div style="margin-top:14px;">
            {{ $penerimaList->links() }}
        </div>
    @endif
</div>
@endsection
