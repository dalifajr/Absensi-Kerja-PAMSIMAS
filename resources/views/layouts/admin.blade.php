<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0b57d0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Panel Admin - HAMP PAMSIMAS 2026')</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('icons/app-icon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app-m3.css') }}?v={{ filemtime(public_path('css/app-m3.css')) }}">
    @stack('head')
</head>
<body>
<header class="app-topbar no-print">
    <a href="{{ route('admin.dashboard') }}" class="app-brand">
        <img src="{{ asset('icons/app-icon.svg') }}" alt="Logo HAMP" width="32" height="32" style="border-radius: 8px; flex-shrink: 0;">
        <span style="min-width: 0;">
            <span class="app-brand-title">Admin HAMP 2026</span>
            <span class="app-brand-sub">{{ auth()->user()?->name }}</span>
        </span>
    </a>

    <div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
        <a href="{{ route('petugas.absensi.create') }}" class="btn btn-tonal btn-sm">Input Absen</a>
        <form method="POST" action="{{ route('admin.logout') }}" style="margin: 0;">
            @csrf
            <button type="submit" class="btn btn-outlined btn-sm">Keluar</button>
        </form>
    </div>
</header>

<div class="admin-layout">
    <aside class="admin-sidebar no-print" aria-label="Menu Admin Desktop">
        <a href="{{ route('admin.dashboard') }}" class="sidebar-link {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">Ringkasan Admin</a>
        <a href="{{ route('admin.rekap-hok.index') }}" class="sidebar-link {{ request()->routeIs('admin.rekap-hok.*') ? 'is-active' : '' }}">Rekap HOK &amp; Upah</a>
        <a href="{{ route('admin.petugas.index') }}" class="sidebar-link {{ request()->routeIs('admin.petugas.*') ? 'is-active' : '' }}">Data Petugas</a>
        <a href="{{ route('admin.penerima.index') }}" class="sidebar-link {{ request()->routeIs('admin.penerima.index') ? 'is-active' : '' }}">Penerima Manfaat</a>
        <a href="{{ route('admin.penerima.import') }}" class="sidebar-link {{ request()->routeIs('admin.penerima.import*') ? 'is-active' : '' }}">Import PDF Verifikasi</a>
        <a href="{{ route('admin.absensi.index') }}" class="sidebar-link {{ request()->routeIs('admin.absensi.*') ? 'is-active' : '' }}">Moderasi Absensi</a>
        <a href="{{ route('admin.pengaturan.edit') }}" class="sidebar-link {{ request()->routeIs('admin.pengaturan.*') ? 'is-active' : '' }}">Pengaturan &amp; PIN</a>
        <hr style="width:100%; border:none; border-top:1px solid var(--outline-variant); margin:8px 0;">
        <a href="{{ route('home') }}" class="sidebar-link">Lihat Beranda Proyek</a>
        <a href="{{ route('petugas.daftar') }}" class="sidebar-link">Portal Petugas</a>
    </aside>

    <main class="app-main admin-main">
        @if(session('success'))
            <div class="alert alert-success no-print" role="status">{{ session('success') }}</div>
        @endif
        @if(session('warning'))
            <div class="alert alert-warning no-print" role="alert">{{ session('warning') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-error no-print" role="alert">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </main>
</div>

{{-- Bottom Nav Khusus Admin di Smartphone --}}
<nav class="bottom-nav admin-bottom-nav no-print" aria-label="Navigasi Admin Mobile">
    <a href="{{ route('admin.dashboard') }}" class="bottom-nav-item {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">
        <span class="bottom-nav-pill" aria-hidden="true">
            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/></svg>
        </span>
        <span>Ringkasan</span>
    </a>
    <a href="{{ route('admin.rekap-hok.index') }}" class="bottom-nav-item {{ request()->routeIs('admin.rekap-hok.*') ? 'is-active' : '' }}">
        <span class="bottom-nav-pill" aria-hidden="true">
            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </span>
        <span>Upah HOK</span>
    </a>
    <a href="{{ route('admin.penerima.index') }}" class="bottom-nav-item {{ request()->routeIs('admin.penerima.*') ? 'is-active' : '' }}">
        <span class="bottom-nav-pill" aria-hidden="true">
            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </span>
        <span>Penerima</span>
    </a>
    <button type="button" id="openAdminMenuBtn" class="bottom-nav-item {{ request()->routeIs('admin.petugas.*', 'admin.pengaturan.*', 'admin.absensi.*') ? 'is-active' : '' }}" aria-expanded="false" aria-controls="adminMenuSheet">
        <span class="bottom-nav-pill" aria-hidden="true">
            <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
        </span>
        <span>Menu</span>
    </button>
</nav>

{{-- Bottom Sheet Menu Lainnya untuk Admin Smartphone --}}
<div id="adminMenuSheet" class="sheet-backdrop no-print" style="display: none;" role="dialog" aria-modal="true" aria-label="Menu Admin Lainnya">
    <div class="sheet-panel">
        <div class="sheet-handle"></div>
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
            <h2 class="section-title" style="margin:0;">Menu Admin</h2>
            <button type="button" id="closeAdminMenuBtn" class="btn btn-outlined btn-sm">Tutup</button>
        </div>
        <div class="stack">
            <a href="{{ route('admin.petugas.index') }}" class="btn btn-tonal btn-full" style="justify-content:flex-start;">Kelola Data Petugas &amp; Tarif HOK</a>
            <a href="{{ route('admin.penerima.import') }}" class="btn btn-tonal btn-full" style="justify-content:flex-start;">Import Penerima dari File PDF</a>
            <a href="{{ route('admin.absensi.index') }}" class="btn btn-tonal btn-full" style="justify-content:flex-start;">Moderasi Log Absensi &amp; Foto</a>
            <a href="{{ route('admin.pengaturan.edit') }}" class="btn btn-tonal btn-full" style="justify-content:flex-start;">Pengaturan Target, HOK &amp; PIN 4 Digit</a>
            <a href="{{ route('petugas.daftar') }}" class="btn btn-outlined btn-full" style="justify-content:flex-start;">Buka Portal Petugas</a>
            <a href="{{ route('home') }}" class="btn btn-outlined btn-full" style="justify-content:flex-start;">Lihat Beranda Proyek</a>
        </div>
    </div>
</div>

@include('components.download-progress-modal')

<script>
(function () {
    const openBtn = document.getElementById('openAdminMenuBtn');
    const closeBtn = document.getElementById('closeAdminMenuBtn');
    const sheet = document.getElementById('adminMenuSheet');

    function setOpen(state) {
        if (!sheet) return;
        sheet.style.display = state ? 'flex' : 'none';
        if (openBtn) openBtn.setAttribute('aria-expanded', state ? 'true' : 'false');
    }

    if (openBtn) openBtn.addEventListener('click', () => setOpen(true));
    if (closeBtn) closeBtn.addEventListener('click', () => setOpen(false));
    if (sheet) sheet.addEventListener('click', (e) => { if (e.target === sheet) setOpen(false); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setOpen(false); });
})();
</script>
@stack('scripts')
</body>
</html>
