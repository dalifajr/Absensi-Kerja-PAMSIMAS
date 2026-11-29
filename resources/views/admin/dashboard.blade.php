@extends('layouts.admin')

@section('title', 'Ringkasan Admin - HAMP PAMSIMAS 2026')

@section('content')
<div class="stack">
    <div>
        <h1 class="page-title">Ringkasan Admin</h1>
        <p class="page-subtitle">{{ $metrics['setting']->nama_proyek }}</p>
    </div>

    {{-- Ringkasan Biaya HOK & Realisasi --}}
    <div class="grid-stats">
        <div class="card">
            <div class="stat-label">SR Selesai</div>
            <div class="stat-value" style="color:var(--tertiary);">{{ $metrics['sr_selesai'] }} / {{ $metrics['target_sr'] }}</div>
            <div class="muted" style="font-size:12px;">{{ $metrics['persen_sr'] }}% tercapai</div>
        </div>
        <div class="card">
            <div class="stat-label">Pipa Terpasang</div>
            <div class="stat-value" style="color:var(--secondary);">{{ number_format($metrics['total_pipa_meter'], 0, ',', '.') }} m</div>
            <div class="muted" style="font-size:12px;">{{ $metrics['total_sesi_pipa'] }} sesi kerja</div>
        </div>
        <div class="card" style="background:var(--primary-container); border-color:#a8c7fa;">
            <div class="stat-label" style="color:var(--on-primary-container);">Upah HOK Bulan Ini</div>
            <div class="stat-value" style="font-size:1.3rem; color:var(--on-primary-container);">
                Rp {{ number_format($rekapBulanIni['grand_total_upah'], 0, ',', '.') }}
            </div>
            <div style="font-size:12px; color:var(--on-primary-container);">{{ $rekapBulanIni['grand_total_hok'] }} HOK tercatat</div>
        </div>
        <div class="card">
            <div class="stat-label">Total Akumulasi Upah</div>
            <div class="stat-value" style="font-size:1.3rem;">
                Rp {{ number_format($rekapTotal['grand_total_upah'], 0, ',', '.') }}
            </div>
            <div class="muted" style="font-size:12px;">{{ $rekapTotal['grand_total_hok'] }} total HOK</div>
        </div>
    </div>

    {{-- Aksi Cepat Admin --}}
    <section class="card">
        <h2 class="section-title">Aksi Cepat</h2>
        <div class="grid-2">
            <a href="{{ route('admin.rekap-hok.index') }}" class="btn btn-primary btn-full">Lihat Rekap HOK &amp; PDF</a>
            <a href="{{ route('admin.ekspor-pekerjaan') }}" class="btn btn-tonal btn-full">Ekspor Semua Pekerjaan &amp; Foto (ZIP)</a>
            <a href="{{ route('admin.pengaturan.edit') }}" class="btn btn-outlined btn-full">Atur PIN 4 Digit &amp; Tarif HOK</a>
            <a href="{{ route('admin.petugas.index') }}" class="btn btn-outlined btn-full">Kelola Petugas ({{ $metrics['total_petugas_aktif'] }} Aktif)</a>
            <a href="{{ route('admin.penerima.import') }}" class="btn btn-outlined btn-full" style="grid-column: 1 / -1;">Import Penerima dari File PDF</a>
        </div>
    </section>

    {{-- Aktivitas Lapangan Terbaru --}}
    <section class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:12px;">
            <h2 class="section-title" style="margin:0;">Laporan Lapangan Terbaru</h2>
            <a href="{{ route('admin.absensi.index') }}" style="font-size:13px; font-weight:700;">Kelola Semua</a>
        </div>

        @if($recentActivities->isEmpty())
            <div class="empty-state">
                <div style="font-weight:700; margin-bottom:4px;">Belum ada laporan pekerjaan</div>
                <p class="muted" style="margin:0 0 12px; font-size:14px;">Laporan dari petugas lapangan akan muncul otomatis di sini.</p>
                <a href="{{ route('petugas.absensi.create') }}" class="btn btn-primary btn-sm">Input Absensi Pertama</a>
            </div>
        @else
            <div class="stack">
                @foreach($recentActivities as $item)
                    <div class="card-tonal">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                            <div>
                                <span class="badge {{ $item->isSr() ? 'badge-primary' : 'badge-neutral' }}">{{ $item->jenisLabel() }}</span>
                                @if($item->penerimaBantuan)
                                    <strong style="margin-left:6px;">{{ $item->penerimaBantuan->nama }}</strong>
                                @elseif($item->panjang_pipa_meter)
                                    <strong style="margin-left:6px;">{{ number_format((float) $item->panjang_pipa_meter, 1, ',', '.') }} m</strong>
                                @endif
                            </div>
                            <span class="muted" style="font-size:12px; white-space:nowrap;">{{ $item->tanggal->translatedFormat('d M Y') }}</span>
                        </div>
                        <p style="margin:8px 0 6px; font-size:14px;">{{ \Illuminate\Support\Str::limit($item->detail_kegiatan, 120) }}</p>
                        <div class="muted" style="font-size:12px; display:flex; flex-wrap:wrap; gap:10px;">
                            <span>Hadir: {{ $item->petugas->count() }} petugas</span>
                            <span>Foto: {{ $item->foto_kegiatan_count }}</span>
                            @if($item->lokasi_titik)
                                <span>Lokasi: {{ $item->lokasi_titik }}</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>
</div>
@endsection
