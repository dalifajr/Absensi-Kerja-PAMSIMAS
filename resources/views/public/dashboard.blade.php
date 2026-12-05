@extends('layouts.app')

@section('title', $metrics['setting']->nama_proyek)

@section('content')
<div class="stack">
    <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
        <div>
            <h1 class="page-title" style="margin:0;">Ringkasan Progres Proyek</h1>
            <p class="page-subtitle" style="margin-top:2px;">{{ $metrics['setting']->nama_proyek }}</p>
        </div>
        <button type="button" data-open-auditor-share class="btn btn-tonal btn-sm">Bagikan ke Auditor</button>
    </div>

    {{-- Progress Utama Sambungan Rumah (SR) --}}
    <section class="card">
        <div style="display:flex; justify-content:space-between; align-items:baseline; gap:8px; margin-bottom:4px;">
            <h2 class="section-title" style="margin:0;">Realisasi Sambungan Rumah (SR)</h2>
            <span style="font-size:1.25rem; font-weight:800; color:var(--primary);">{{ $metrics['persen_sr'] }}%</span>
        </div>
        <div class="muted" style="font-size:12px; margin-bottom:8px;">
            Progres tahapan SR: <strong>{{ $metrics['total_tahap_sr_tercapai'] }} / {{ $metrics['target_tahap_sr'] }}</strong> tahap
            ({{ $metrics['sr_selesai'] }} rumah sudah Serah Terima)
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
            @php
                $badgeClass = match($metrics['status_jadwal']) {
                    'selesai', 'lebih_cepat' => 'badge-selesai',
                    'perlu_percepatan' => 'badge-danger',
                    'sesuai_jadwal' => 'badge-primary',
                    default => 'badge-neutral',
                };
            @endphp
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
                <h2 class="section-title" style="margin:0;">Estimasi Pekerjaan Selesai</h2>
                <span class="badge {{ $badgeClass }}">{{ $metrics['status_jadwal_label'] }}</span>
            </div>
            @if($metrics['proyeksi_tanggal_selesai'])
                <div class="card-tonal" style="margin-bottom:10px;">
                    <div class="stat-label">Proyeksi Tanggal Selesai Proyek (SR &amp; Pipa)</div>
                    <div style="font-size:1.35rem; font-weight:800; color:var(--primary); margin-top:2px;">
                        {{ $metrics['proyeksi_tanggal_selesai']->translatedFormat('d M Y') }}
                    </div>
                    <div class="muted" style="font-size:13px; margin-top:4px;">
                        Estimasi sisa: <strong>{{ $metrics['estimasi_sisa_hari'] }} hari kerja aktif</strong>
                    </div>
                    <div style="margin-top:8px; padding-top:8px; border-top:1px solid var(--outline-variant); font-size:12px; display:flex; flex-direction:column; gap:4px;">
                        <div>
                            <span class="muted">Kecepatan SR:</span>
                            @if($metrics['kecepatan_sr_persen_per_hari'] > 0)
                                <strong>+{{ $metrics['kecepatan_sr_persen_per_hari'] }}% / hari</strong>
                                ({{ $metrics['kecepatan_sr_tahap_per_hari'] }} tahap/hari, sisa {{ $metrics['estimasi_sisa_hari_sr'] }} hari)
                            @else
                                <span class="muted">Belum ada progres SR</span>
                            @endif
                        </div>
                        @if($metrics['target_pipa_meter'])
                            <div>
                                <span class="muted">Kecepatan Jalur Pipa:</span>
                                @if($metrics['kecepatan_pipa_meter_per_hari'] > 0)
                                    <strong>{{ number_format($metrics['kecepatan_pipa_meter_per_hari'], 1, ',', '.') }} m / hari</strong>
                                    (+{{ $metrics['kecepatan_pipa_persen_per_hari'] }}%/hari, sisa {{ $metrics['estimasi_sisa_hari_pipa'] }} hari)
                                @else
                                    <span class="muted">Belum ada meter pipa tercatat</span>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            @else
                <div class="card-tonal" style="margin-bottom:10px;">
                    <div style="font-weight:700;">Belum Cukup Data Proyeksi</div>
                    <div class="muted" style="font-size:13px; margin-top:4px;">
                        Estimasi otomatis muncul segera setelah ada pergerakan tahapan SR atau meter jalur pipa terpasang.
                    </div>
                </div>
            @endif

            <div style="display:flex; justify-content:space-between; font-size:13px; padding-top:8px; border-top:1px solid var(--surface-container-high);">
                <span class="muted">Mulai Proyek</span>
                <strong>{{ $metrics['setting']->tanggal_mulai?->translatedFormat('d M Y') ?? '-' }}</strong>
            </div>
            <div style="display:flex; justify-content:space-between; align-items:baseline; gap:8px; font-size:13px; margin-top:6px;">
                <span class="muted">Target Selesai</span>
                <span style="text-align:right;">
                    <strong>{{ $metrics['setting']->target_selesai?->translatedFormat('d M Y') ?? '-' }}</strong>
                    @if($metrics['sisa_hari_kalender_target'] !== null)
                        <span class="muted" style="font-size:12px;">
                            @if($metrics['sisa_hari_kalender_target'] > 0)
                                (sisa {{ $metrics['sisa_hari_kalender_target'] }} hari)
                            @elseif($metrics['sisa_hari_kalender_target'] === 0)
                                (hari ini)
                            @else
                                (lewat {{ abs($metrics['sisa_hari_kalender_target']) }} hari)
                            @endif
                        </span>
                    @endif
                </span>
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
            Gunakan tombol <strong>Bagikan ke Auditor</strong> di atas untuk membuat tautan laporan pekerjaan saja (tanpa absensi &amp; HOK).
        </p>
    </section>
</div>

@include('components.auditor-share-modal')
@endsection
