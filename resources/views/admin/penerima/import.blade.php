@extends('layouts.admin')

@section('title', 'Import PDF Penerima Manfaat - Admin HAMP 2026')

@section('content')
<div class="stack">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
        <div>
            <h1 class="page-title">Import Penerima dari File PDF</h1>
            <p class="page-subtitle">Baris dengan keterangan "Masyarakat Tidak masuk kategori MBR" atau "Tidak Layak" otomatis dilewati.</p>
        </div>
        <a href="{{ route('admin.penerima.index') }}" class="btn btn-outlined btn-sm">Kembali ke Daftar</a>
    </div>

    <section class="card">
        <h2 class="section-title">1. Unggah File PDF Hasil Verifikasi</h2>
        <form method="POST" action="{{ route('admin.penerima.import.preview') }}" enctype="multipart/form-data">
            @csrf
            <div class="form-group">
                <label class="form-label" for="pdf_file">File PDF Verifikasi (.pdf)</label>
                <input id="pdf_file" type="file" name="pdf_file" accept="application/pdf,.pdf" class="form-control" required>
                <div class="form-help">Data tidak langsung disimpan; Anda akan melihat pratinjau terlebih dahulu.</div>
            </div>
            <button type="submit" class="btn btn-primary">Baca &amp; Pratinjau PDF</button>
        </form>
    </section>

    @if(is_array($preview))
        <section class="card">
            <h2 class="section-title">2. Pratinjau Hasil Pembacaan: {{ $preview['filename'] }}</h2>

            <div class="grid-stats" style="margin-bottom:14px;">
                <div class="card-tonal">
                    <div class="stat-label">Total Terbaca</div>
                    <div class="stat-value">{{ $preview['total_parsed'] }}</div>
                </div>
                <div class="card-tonal" style="background:var(--tertiary-container);">
                    <div class="stat-label" style="color:var(--on-tertiary-container);">Layak (Diusulkan)</div>
                    <div class="stat-value" style="color:var(--on-tertiary-container);">{{ count($preview['eligible']) }}</div>
                </div>
                <div class="card-tonal" style="background:var(--error-container);">
                    <div class="stat-label" style="color:var(--on-error-container);">Non-MBR Dilewati</div>
                    <div class="stat-value" style="color:var(--on-error-container);">{{ count($preview['skipped']) }}</div>
                </div>
                <div class="card-tonal" style="background:var(--warning-container);">
                    <div class="stat-label" style="color:var(--on-warning-container);">Duplikat Nama</div>
                    <div class="stat-value" style="color:var(--on-warning-container);">{{ count($preview['duplicate_names']) }}</div>
                </div>
            </div>

            @if(! empty($preview['duplicate_names']))
                <div class="alert alert-warning">
                    Potensi duplikat nama terdeteksi di dalam PDF:
                    <strong>{{ implode(', ', $preview['duplicate_names']) }}</strong>.
                    Anda dapat melepas centang pada baris yang tidak ingin dimasukkan.
                </div>
            @endif

            <form method="POST" action="{{ route('admin.penerima.import.commit') }}">
                @csrf

                <label class="check-card" style="margin-bottom:12px;">
                    <input type="checkbox" name="skip_existing" value="1" checked>
                    <span style="font-size:14px; font-weight:600;">Lewati otomatis jika ID CPM sudah ada di database</span>
                </label>

                <div style="display:flex; gap:8px; margin-bottom:12px;">
                    <button type="button" id="checkAllImport" class="btn btn-outlined btn-sm">Pilih Semua</button>
                    <button type="button" id="uncheckAllImport" class="btn btn-outlined btn-sm">Kosongkan</button>
                </div>

                <div class="stack" style="max-height:420px; overflow-y:auto; padding-right:4px; margin-bottom:14px;">
                    @foreach($preview['eligible'] as $idx => $row)
                        <label class="check-card {{ $row['is_duplicate_in_file'] ? '' : 'is-selected' }}">
                            <input type="checkbox" class="import-cb" name="selected[]" value="{{ $idx }}" {{ $row['already_exists_in_db'] ? '' : 'checked' }}>
                            <div style="min-width:0; flex:1;">
                                <div style="font-weight:700; font-size:14px;">
                                    #{{ $row['no_urut_pdf'] }} {{ $row['nama'] }}
                                </div>
                                <div class="muted" style="font-size:12px;">
                                    ID: {{ $row['id_cpm'] }} &middot; {{ $row['desa'] }}, {{ $row['kecamatan'] }}
                                </div>
                                <div style="margin-top:4px; display:flex; gap:6px; flex-wrap:wrap;">
                                    @if($row['is_duplicate_in_file'])
                                        <span class="badge badge-danger">Duplikat di PDF</span>
                                    @endif
                                    @if($row['already_exists_in_db'])
                                        <span class="badge badge-warning">Sudah Ada di DB</span>
                                    @endif
                                </div>
                            </div>
                        </label>
                    @endforeach
                </div>

                <button type="submit" class="btn btn-primary btn-full">Impor Baris Terpilih ke Database</button>
            </form>

            @if(! empty($preview['skipped']))
                <details style="margin-top:16px;">
                    <summary style="cursor:pointer; font-weight:700; font-size:14px; color:var(--error);">
                        Lihat {{ count($preview['skipped']) }} Baris Non-MBR / Tidak Layak yang Dilewati
                    </summary>
                    <div class="stack" style="margin-top:10px;">
                        @foreach($preview['skipped'] as $s)
                            <div class="card-tonal" style="font-size:13px;">
                                <strong>#{{ $s['no_urut_pdf'] }} {{ $s['nama'] }}</strong> ({{ $s['id_cpm'] }})
                                <div class="muted">{{ $s['skip_reason'] }}</div>
                            </div>
                        @endforeach
                    </div>
                </details>
            @endif
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
document.getElementById('checkAllImport')?.addEventListener('click', () => {
    document.querySelectorAll('.import-cb').forEach((c) => { c.checked = true; });
});
document.getElementById('uncheckAllImport')?.addEventListener('click', () => {
    document.querySelectorAll('.import-cb').forEach((c) => { c.checked = false; });
});
</script>
@endpush
