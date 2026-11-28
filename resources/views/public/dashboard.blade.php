@extends('layouts.app')

@section('title', $metrics['setting']->nama_proyek)

@section('content')
<div class="stack">
    {{-- Kartu Hero Ringkasan Publik --}}
    <section class="card-primary-tonal">
        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap;">
            <div>
                <div style="font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; opacity:0.85;">
                    Dashboard Monitoring Proyek
                </div>
                <h1 class="page-title" style="color:var(--on-primary-container); margin-top:4px;">
                    {{ $metrics['setting']->nama_proyek }}
                </h1>
                <p style="margin:4px 0 0; font-size:14px; opacity:0.9;">
                    Desa {{ $metrics['setting']->desa_default }}, Kec. {{ $metrics['setting']->kecamatan_default }}
                </p>
            </div>
            @php
                $badgeClass = match($metrics['status_jadwal']) {
                    'selesai', 'lebih_cepat' => 'badge-selesai',
                    'perlu_percepatan' => 'badge-danger',
                    'sesuai_jadwal' => 'badge-primary',
                    default => 'badge-neutral',
                };
            @endphp
            <span class="badge {{ $badgeClass }}">{{ $metrics['status_jadwal_label'] }}</span>
        </div>

        <div style="margin-top:16px; display:flex; flex-wrap:wrap; gap:10px;">
            <a href="{{ route('petugas.login') }}" class="btn btn-primary btn-pill">
                Masuk Petugas (PIN 4 Digit)
            </a>
            <a href="{{ route('admin.login') }}" class="btn btn-outlined btn-pill" style="background:rgba(255,255,255,0.85);">
                Login Admin
            </a>
        </div>
    </section>

    {{-- Progress Utama Sambungan Rumah (SR) --}}
    <section class="card">
        <div style="display:flex; justify-content:space-between; align-items:baseline; gap:8px; margin-bottom:8px;">
            <h2 class="section-title" style="margin:0;">Realisasi Sambungan Rumah (SR)</h2>
            <span style="font-size:1.25rem; font-weight:800; color:var(--primary);">{{ $metrics['persen_sr'] }}%</span>
        </div>

        <div class="progress-track" role="progressbar" aria-valuenow="{{ $metrics['persen_sr'] }}" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-fill {{ $metrics['persen_sr'] >= 100 ? 'is-success' : '' }}" style="width: {{ $metrics['persen_sr'] }}%;"></div>
        </div>

        <div class="grid-stats" style="margin-top:14px;">
            <div class="card-tonal">
                <div class="stat-label">Target SR</div>
                <div class="stat-value">{{ $metrics['target_sr'] }}</div>
                <div class="muted" style="font-size:12px;">{{ $metrics['total_penerima'] }} penerima terdata</div>
            </div>
            <div class="card-tonal" style="background:var(--tertiary-container);">
                <div class="stat-label" style="color:var(--on-tertiary-container);">SR Selesai</div>
                <div class="stat-value" style="color:var(--on-tertiary-container);">{{ $metrics['sr_selesai'] }}</div>
                <div style="font-size:12px; color:var(--on-tertiary-container);">Titik tuntas</div>
            </div>
            <div class="card-tonal" style="background:var(--warning-container);">
                <div class="stat-label" style="color:var(--on-warning-container);">Dalam Progres</div>
                <div class="stat-value" style="color:var(--on-warning-container);">{{ $metrics['sr_progres'] }}</div>
                <div style="font-size:12px; color:var(--on-warning-container);">Sedang dikerjakan</div>
            </div>
            <div class="card-tonal">
                <div class="stat-label">Belum Dimulai</div>
                <div class="stat-value">{{ $metrics['sr_belum'] }}</div>
                <div class="muted" style="font-size:12px;">Sisa {{ $metrics['sisa_sr'] }} dari target</div>
            </div>
        </div>
    </section>

    {{-- Estimasi Pekerjaan Selesai & Realisasi Jalur Pipa --}}
    <div class="grid-2">
        <section class="card">
            <h2 class="section-title">Estimasi Pekerjaan Selesai</h2>
            @if($metrics['proyeksi_tanggal_selesai'])
                <div class="card-tonal" style="margin-bottom:10px;">
                    <div class="stat-label">Proyeksi Tanggal Selesai SR</div>
                    <div style="font-size:1.35rem; font-weight:800; color:var(--primary); margin-top:2px;">
                        {{ $metrics['proyeksi_tanggal_selesai']->translatedFormat('d M Y') }}
                    </div>
                    <div class="muted" style="font-size:13px; margin-top:4px;">
                        Kecepatan rata-rata: <strong>{{ $metrics['rata_rata_sr_per_hari'] }} SR / hari kerja</strong>
                        ({{ $metrics['estimasi_sisa_hari'] }} hari kerja tersisa)
                    </div>
                </div>
            @else
                <div class="card-tonal" style="margin-bottom:10px;">
                    <div style="font-weight:700;">Belum Cukup Data Proyeksi</div>
                    <div class="muted" style="font-size:13px; margin-top:4px;">
                        Estimasi otomatis akan muncul setelah minimal 1 titik SR ditandai selesai oleh petugas lapangan.
                    </div>
                </div>
            @endif

            <div style="display:flex; justify-content:space-between; font-size:13px; padding-top:8px; border-top:1px solid var(--surface-container-high);">
                <span class="muted">Mulai Proyek</span>
                <strong>{{ $metrics['setting']->tanggal_mulai?->translatedFormat('d M Y') ?? '-' }}</strong>
            </div>
            <div style="display:flex; justify-content:space-between; font-size:13px; margin-top:6px;">
                <span class="muted">Target Selesai</span>
                <strong>{{ $metrics['setting']->target_selesai?->translatedFormat('d M Y') ?? '-' }}</strong>
            </div>
        </section>

        <section class="card">
            <div style="display:flex; justify-content:space-between; align-items:baseline; gap:8px; margin-bottom:8px;">
                <h2 class="section-title" style="margin:0;">Pemasangan Jalur Pipa</h2>
                @if($metrics['persen_pipa'] !== null)
                    <span style="font-weight:800; color:var(--secondary);">{{ $metrics['persen_pipa'] }}%</span>
                @endif
            </div>

            @if($metrics['persen_pipa'] !== null)
                <div class="progress-track" style="margin-bottom:12px;">
                    <div class="progress-fill" style="width: {{ $metrics['persen_pipa'] }}%; background: var(--secondary);"></div>
                </div>
            @endif

            <div class="grid-stats" style="grid-template-columns: repeat(2, minmax(0, 1fr));">
                <div class="card-tonal">
                    <div class="stat-label">Pipa Terpasang</div>
                    <div class="stat-value" style="font-size:1.35rem;">{{ number_format($metrics['total_pipa_meter'], 0, ',', '.') }} m</div>
                    @if($metrics['target_pipa_meter'])
                        <div class="muted" style="font-size:12px;">Target {{ number_format($metrics['target_pipa_meter'], 0, ',', '.') }} m</div>
                    @endif
                </div>
                <div class="card-tonal">
                    <div class="stat-label">Sesi Kerja Pipa</div>
                    <div class="stat-value" style="font-size:1.35rem;">{{ $metrics['total_sesi_pipa'] }}</div>
                    <div class="muted" style="font-size:12px;">Laporan tercatat</div>
                </div>
            </div>
        </section>
    </div>

    {{-- Ringkasan Dokumentasi & Informasi Akses --}}
    <section class="card">
        <h2 class="section-title">Ringkasan Aktivitas Lapangan</h2>
        <div class="grid-stats" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
            <div class="card-tonal">
                <div class="stat-label">Laporan</div>
                <div class="stat-value" style="font-size:1.3rem;">{{ $metrics['total_kegiatan'] }}</div>
            </div>
            <div class="card-tonal">
                <div class="stat-label">Foto</div>
                <div class="stat-value" style="font-size:1.3rem;">{{ $metrics['total_foto'] }}</div>
            </div>
            <div class="card-tonal">
                <div class="stat-label">Petugas Aktif</div>
                <div class="stat-value" style="font-size:1.3rem;">{{ $metrics['total_petugas_aktif'] }}</div>
            </div>
        </div>
        <p class="muted" style="font-size:13px; margin:12px 0 0;">
            Pembaruan terakhir:
            <strong>{{ $metrics['terakhir_update'] ? $metrics['terakhir_update']->translatedFormat('d M Y, H:i') . ' WIB' : 'Belum ada laporan masuk' }}</strong>.
            Untuk mencatat absensi, melihat daftar penerima manfaat, atau foto kegiatan, silakan masuk menggunakan PIN Petugas.
        </p>
    </section>
</div>
@endsection
