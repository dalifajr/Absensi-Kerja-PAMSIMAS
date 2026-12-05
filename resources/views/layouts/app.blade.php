<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0b57d0">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'HAMP PAMSIMAS 2026')</title>
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('icons/app-icon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app-m3.css') }}?v={{ filemtime(public_path('css/app-m3.css')) }}">
    @stack('head')
</head>
<body>
@php
    $isPetugasAuth = auth()->check() || (bool) session('petugas_pin_authenticated', false);
    $showBottomNav = $showBottomNav ?? $isPetugasAuth;
@endphp

<header class="app-topbar">
    <a href="{{ route('home') }}" class="app-brand">
        <img src="{{ asset('icons/app-icon.svg') }}" alt="Logo HAMP" width="32" height="32" style="border-radius: 8px; flex-shrink: 0;">
        <span style="min-width: 0;">
            <span class="app-brand-title">HAMP PAMSIMAS 2026</span>
            <span class="app-brand-sub">Desa Tanjung Makmur</span>
        </span>
    </a>

    <div style="display: flex; align-items: center; gap: 8px; flex-shrink: 0;">
        @if(auth()->check())
            <a href="{{ route('admin.dashboard') }}" class="btn btn-tonal btn-sm">Admin</a>
        @elseif($isPetugasAuth)
            <form method="POST" action="{{ route('petugas.logout') }}" style="margin: 0;">
                @csrf
                <button type="submit" class="btn btn-outlined btn-sm">Keluar</button>
            </form>
        @elseif(! request()->routeIs('petugas.login'))
            <a href="{{ route('petugas.login') }}" class="btn btn-primary btn-sm">Masuk</a>
        @endif
    </div>
</header>

<div class="app-shell">
    <main class="app-main {{ $showBottomNav ? '' : 'no-bottom-nav' }}">
        @if(session('success'))
            <div class="alert alert-success" role="status">{{ session('success') }}</div>
        @endif
        @if(session('warning'))
            <div class="alert alert-warning" role="alert">{{ session('warning') }}</div>
        @endif
        @if($errors->any())
            <div class="alert alert-error" role="alert">
                @foreach($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </main>
</div>

@if($showBottomNav)
<nav class="bottom-nav" aria-label="Navigasi Petugas">
    <a href="{{ route('home') }}" class="bottom-nav-item {{ request()->routeIs('home') ? 'is-active' : '' }}">
        <span class="bottom-nav-pill" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5L12 3l9 7.5"/><path d="M5 9.5V20h14V9.5"/></svg>
        </span>
        <span>Beranda</span>
    </a>
    <a href="{{ route('petugas.absensi.create') }}" class="bottom-nav-item {{ request()->routeIs('petugas.absensi.*') ? 'is-active' : '' }}">
        <span class="bottom-nav-pill" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/></svg>
        </span>
        <span>Input Absen</span>
    </a>
    <a href="{{ route('petugas.daftar') }}" class="bottom-nav-item {{ request()->routeIs('petugas.daftar', 'petugas.penerima.*') ? 'is-active' : '' }}">
        <span class="bottom-nav-pill" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6h11M9 12h11M9 18h11M4 6h.01M4 12h.01M4 18h.01"/></svg>
        </span>
        <span>Data &amp; Kerja</span>
    </a>
    <a href="{{ route('petugas.rekap') }}" class="bottom-nav-item {{ request()->routeIs('petugas.rekap') ? 'is-active' : '' }}">
        <span class="bottom-nav-pill" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
        </span>
        <span>Rekap</span>
    </a>
</nav>
@endif

{{-- Lightbox Foto Global --}}
<div id="photoLightbox" style="display:none; position:fixed; inset:0; z-index:100; background:rgba(0,0,0,0.92); padding:16px; flex-direction:column; align-items:center; justify-content:center;" role="dialog" aria-modal="true" aria-label="Pratinjau Foto">
    <button type="button" id="closeLightboxBtn" style="position:absolute; top:14px; right:14px; min-width:48px; min-height:48px; border-radius:24px; border:none; background:#ffffff; color:#191c20; font-size:20px; font-weight:800; cursor:pointer;">&times;</button>
    <img id="lightboxImg" src="" alt="Foto Dokumentasi" style="max-width:100%; max-height:82dvh; border-radius:12px; object-fit:contain;">
    <p id="lightboxCaption" style="color:#ffffff; margin:12px 0 0; font-size:14px; text-align:center;"></p>
</div>

@include('components.download-progress-modal')

<script>
(function () {
    const box = document.getElementById('photoLightbox');
    const img = document.getElementById('lightboxImg');
    const cap = document.getElementById('lightboxCaption');
    const closeBtn = document.getElementById('closeLightboxBtn');

    window.openPhotoLightbox = function (src, caption) {
        img.src = src;
        cap.textContent = caption || '';
        box.style.display = 'flex';
    };

    function closeBox() {
        box.style.display = 'none';
        img.src = '';
    }

    if (closeBtn) closeBtn.addEventListener('click', closeBox);
    if (box) box.addEventListener('click', function (e) { if (e.target === box) closeBox(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && box.style.display === 'flex') closeBox(); });
    document.addEventListener('click', function (e) {
        const trigger = e.target.closest('[data-lightbox-src]');
        if (!trigger) return;
        window.openPhotoLightbox(trigger.dataset.lightboxSrc, trigger.dataset.lightboxCaption || '');
    });
})();
</script>
@stack('scripts')
</body>
</html>
