<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0b57d0">
    <title>@yield('title', 'Laporan Pekerjaan Auditor - HAMP PAMSIMAS 2026')</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('icons/app-icon.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/app-m3.css') }}?v={{ filemtime(public_path('css/app-m3.css')) }}">
</head>
<body>
<header class="app-topbar">
    <div class="app-brand">
        <img src="{{ asset('icons/app-icon.svg') }}" alt="Logo HAMP" width="32" height="32" style="border-radius: 8px; flex-shrink: 0;">
        <span style="min-width: 0;">
            <span class="app-brand-title">{{ $setting->nama_proyek ?? 'HAMP PAMSIMAS 2026' }}</span>
            <span class="app-brand-sub">Desa {{ $setting->desa_default ?? 'Tanjung Makmur' }}, Kec. {{ $setting->kecamatan_default ?? 'Sinar Peninjauan' }}</span>
        </span>
    </div>
    <span class="badge badge-primary" style="flex-shrink:0;">Tampilan Auditor</span>
</header>

<div class="app-shell">
    <main class="app-main no-bottom-nav">
        @yield('content')
    </main>
</div>

{{-- Lightbox Foto untuk Auditor --}}
<div id="photoLightbox" style="display:none; position:fixed; inset:0; z-index:100; background:rgba(0,0,0,0.92); padding:16px; flex-direction:column; align-items:center; justify-content:center;" role="dialog" aria-modal="true" aria-label="Pratinjau Foto">
    <button type="button" id="closeLightboxBtn" style="position:absolute; top:14px; right:14px; min-width:48px; min-height:48px; border-radius:24px; border:none; background:#ffffff; color:#191c20; font-size:20px; font-weight:800; cursor:pointer;">&times;</button>
    <img id="lightboxImg" src="" alt="Foto Dokumentasi Pekerjaan" style="max-width:100%; max-height:82dvh; border-radius:12px; object-fit:contain;">
    <p id="lightboxCaption" style="color:#ffffff; margin:12px 0 0; font-size:14px; text-align:center;"></p>
</div>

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
</body>
</html>
