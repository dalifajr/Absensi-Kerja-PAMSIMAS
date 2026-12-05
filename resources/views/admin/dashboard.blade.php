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
        <div class="card">
            <div class="stat-label">Upah HOK ({{ now()->translatedFormat('M Y') }})</div>
            <div class="stat-value" style="font-size:1.3rem;">
                Rp {{ number_format($rekapBulanIni['grand_total_upah'], 0, ',', '.') }}
            </div>
            <div class="muted" style="font-size:12px;">{{ $rekapBulanIni['grand_total_hok'] }} HOK bulan ini</div>
        </div>
        <div class="card" style="background:var(--primary-container); border-color:#a8c7fa;">
            <div class="stat-label" style="color:var(--on-primary-container);">Total Akumulasi Upah HOK</div>
            <div class="stat-value" style="font-size:1.3rem; color:var(--on-primary-container);">
                Rp {{ number_format($rekapTotal['grand_total_upah'], 0, ',', '.') }}
            </div>
            <div style="font-size:12px; color:var(--on-primary-container);">{{ $rekapTotal['grand_total_hok'] }} total HOK (SR: {{ $rekapTotal['total_kegiatan_sr'] }} &middot; Pipa: {{ $rekapTotal['total_kegiatan_pipa'] }})</div>
        </div>
    </div>

    {{-- Kontrol Pagu Anggaran HOK (Dana Program HAMP) --}}
    <section class="card">
        @php
            $budgetBadgeClass = match($hokBudget['status_anggaran']) {
                'aman' => 'badge-selesai',
                'waspada' => 'badge-progres',
                'overbudget' => 'badge-danger',
                default => 'badge-neutral',
            };
        @endphp
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
            <h2 class="section-title" style="margin:0;">Kontrol Pagu HOK (Dana Program HAMP)</h2>
            <span class="badge {{ $budgetBadgeClass }}">{{ $hokBudget['status_anggaran_label'] }}</span>
        </div>

        @if($hokBudget['is_configured'])
            <div style="display:flex; justify-content:space-between; font-size:13px; margin-bottom:6px; flex-wrap:wrap; gap:6px;">
                <span>Serapan Dana HOK: <strong>{{ $hokBudget['persen_serapan'] }}%</strong> (vs Progres SR {{ $hokBudget['persen_progres_sr'] }}%)</span>
                <strong>Rp {{ number_format($hokBudget['realisasi_upah_total'], 0, ',', '.') }} / Rp {{ number_format($hokBudget['pagu_dana_hok'], 0, ',', '.') }}</strong>
            </div>
            <div class="progress-track" style="margin-bottom:12px;">
                <div class="progress-fill {{ $hokBudget['status_anggaran'] === 'aman' ? 'is-success' : '' }}" style="width: {{ min(100, (float) $hokBudget['persen_serapan']) }}%; {{ $hokBudget['status_anggaran'] === 'overbudget' ? 'background:var(--error);' : ($hokBudget['status_anggaran'] === 'waspada' ? 'background:#d97706;' : '') }}"></div>
            </div>
            <div class="grid-stats">
                <div class="card-tonal">
                    <div class="stat-label">Dana Program HAMP</div>
                    <div style="font-size:1.05rem; font-weight:800;">
                        {{ $hokBudget['dana_program_hamp'] ? 'Rp ' . number_format($hokBudget['dana_program_hamp'], 0, ',', '.') : '-' }}
                    </div>
                    <div class="muted" style="font-size:11px;">Porsi HOK: {{ $hokBudget['persen_alokasi_hok'] }}%</div>
                </div>
                <div class="card-tonal">
                    <div class="stat-label">Kuota HOK Otomatis</div>
                    <div style="font-size:1.05rem; font-weight:800; color:var(--primary);">{{ number_format($hokBudget['kuota_hok_realistis'] ?? 0, 0, ',', '.') }} HOK</div>
                    <div class="muted" style="font-size:11px;">Terpakai: {{ $hokBudget['realisasi_hok_total'] }} HOK</div>
                </div>
                <div class="card-tonal">
                    <div class="stat-label">Sisa Dana HOK</div>
                    <div style="font-size:1.05rem; font-weight:800; color:{{ $hokBudget['sisa_dana_hok'] < 0 ? 'var(--error)' : 'var(--tertiary)' }};">
                        Rp {{ number_format($hokBudget['sisa_dana_hok'], 0, ',', '.') }}
                    </div>
                    <div class="muted" style="font-size:11px;">Sisa kuota: &plusmn;{{ number_format($hokBudget['sisa_kuota_hok'] ?? 0, 0, ',', '.') }} HOK</div>
                </div>
                <div class="card-tonal">
                    <div class="stat-label">Kapasitas Hari Tim</div>
                    <div style="font-size:1.05rem; font-weight:800;">{{ $hokBudget['estimasi_hari_tim_penuh'] ?? 0 }} Hari</div>
                    <div class="muted" style="font-size:11px;">{{ $hokBudget['hok_per_sr'] ?? 0 }} HOK / SR</div>
                </div>
            </div>
        @else
            <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
                <p class="muted" style="margin:0; font-size:13px;">Masukkan total <strong>Dana Program HAMP</strong> pada Pengaturan untuk menghitung kuota HOK otomatis &amp; memantau sisa dana upah.</p>
                <a href="{{ route('admin.pengaturan.edit') }}" class="btn btn-tonal btn-sm">Atur Dana HAMP</a>
            </div>
        @endif
    </section>

    {{-- Aksi Cepat Admin --}}
    <section class="card">
        <h2 class="section-title">Aksi Cepat</h2>
        <div class="grid-2">
            <a href="{{ route('admin.rekap-hok.index') }}" class="btn btn-primary btn-full">Lihat Rekap HOK &amp; PDF</a>
            <button type="button" data-open-auditor-share class="btn btn-tonal btn-full">Bagikan Laporan ke Auditor</button>
            <a href="{{ route('admin.ekspor-pekerjaan') }}"
               data-export-download
               data-export-title="Mengemas Arsip ZIP & Foto..."
               data-export-desc="Menyusun PDF laporan, CSV rekap, dan seluruh foto pekerjaan ke dalam arsip ZIP."
               class="btn btn-tonal btn-full">Ekspor Semua Pekerjaan &amp; Foto (ZIP)</a>
            <a href="{{ route('admin.pengaturan.edit') }}" class="btn btn-outlined btn-full">Atur PIN 4 Digit &amp; Tarif HOK</a>
            <a href="{{ route('admin.petugas.index') }}" class="btn btn-outlined btn-full">Kelola Petugas ({{ $metrics['total_petugas_aktif'] }} Aktif)</a>
            <a href="{{ route('admin.penerima.import') }}" class="btn btn-outlined btn-full">Import Penerima dari File PDF</a>
        </div>
    </section>

    {{-- Aktivitas Lapangan Terbaru --}}
    <section class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:12px; flex-wrap:wrap;">
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <h2 class="section-title" style="margin:0;">Laporan Lapangan Terbaru</h2>
                @if(($runningTodayCount ?? 0) > 0)
                    <span class="badge badge-progres">{{ $runningTodayCount }} Berjalan Hari Ini</span>
                @endif
            </div>
            <a href="{{ route('admin.absensi.index') }}" style="font-size:13px; font-weight:700;">Kelola Semua</a>
        </div>

        @if(($staleRunningCount ?? 0) > 0)
            <div class="alert alert-warning" style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:12px; font-size:13px;">
                <span>Ada <strong>{{ $staleRunningCount }} sesi pekerjaan hari sebelumnya</strong> yang masih berstatus Berjalan.</span>
                <form method="POST" action="{{ route('admin.absensi.close-stale') }}" style="margin:0;">
                    @csrf
                    <button type="submit" class="btn btn-tonal btn-sm">Tutup Semua Sesi Lama</button>
                </form>
            </div>
        @endif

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
                                <span class="badge {{ $item->isBerjalan() ? 'badge-progres' : 'badge-selesai' }}">{{ $item->sesiLabel() }}</span>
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

@include('components.auditor-share-modal')
@endsection
