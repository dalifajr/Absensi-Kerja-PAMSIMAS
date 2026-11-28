@php($showBottomNav = false)
@extends('layouts.app')

@section('title', 'Masuk Petugas (PIN 4 Digit)')

@section('content')
<div style="max-width: 420px; margin: 12px auto 0;">
    <section class="card" style="text-align: center; padding: 24px 18px;">
        <div style="width:52px; height:52px; border-radius:16px; background:var(--primary-container); color:var(--on-primary-container); display:flex; align-items:center; justify-content:center; margin:0 auto 12px;">
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        </div>

        <h1 class="page-title" style="margin-bottom:4px;">Masuk Petugas Lapangan</h1>
        <p class="page-subtitle">Masukkan PIN 4 digit yang diberikan oleh Admin</p>

        <form id="pinForm" method="POST" action="{{ route('petugas.login.submit') }}" style="margin-top: 8px;">
            @csrf
            <input type="hidden" name="pin" id="pinInput" value="">

            <div id="pinDots" class="pin-dots {{ $errors->has('pin') ? 'shake' : '' }}" aria-live="polite" aria-label="Indikator PIN">
                <span class="pin-dot" data-dot="0"></span>
                <span class="pin-dot" data-dot="1"></span>
                <span class="pin-dot" data-dot="2"></span>
                <span class="pin-dot" data-dot="3"></span>
            </div>

            @if($lockSeconds > 0)
                <div class="alert alert-error" id="lockAlert" style="text-align:left;">
                    Terlalu banyak percobaan salah. Tunggu <strong id="lockTimer">{{ $lockSeconds }}</strong> detik lagi.
                </div>
            @endif

            <div class="numpad-grid" role="group" aria-label="Papan Angka PIN">
                @foreach([1,2,3,4,5,6,7,8,9] as $digit)
                    <button type="button" class="numpad-key" data-digit="{{ $digit }}" {{ $lockSeconds > 0 ? 'disabled' : '' }}>
                        {{ $digit }}
                    </button>
                @endforeach
                <button type="button" class="numpad-key is-muted" id="clearPinBtn" {{ $lockSeconds > 0 ? 'disabled' : '' }}>
                    Ulangi
                </button>
                <button type="button" class="numpad-key" data-digit="0" {{ $lockSeconds > 0 ? 'disabled' : '' }}>
                    0
                </button>
                <button type="button" class="numpad-key is-muted" id="backspacePinBtn" aria-label="Hapus 1 angka" {{ $lockSeconds > 0 ? 'disabled' : '' }}>
                    Hapus
                </button>
            </div>

            {{-- Fallback input aksesibel bagi pengguna keyboard / screen reader --}}
            <noscript>
                <div class="form-group" style="margin-top:16px; text-align:left;">
                    <label class="form-label" for="pinFallback">PIN 4 Digit</label>
                    <input id="pinFallback" type="password" name="pin" inputmode="numeric" maxlength="4" class="form-control" required>
                    <button type="submit" class="btn btn-primary btn-full" style="margin-top:10px;">Masuk</button>
                </div>
            </noscript>
        </form>

        <div style="margin-top:20px; padding-top:14px; border-top:1px solid var(--surface-container-high); display:flex; justify-content:space-between; gap:8px;">
            <a href="{{ route('home') }}" class="btn btn-outlined btn-sm" style="flex:1;">Kembali</a>
            <a href="{{ route('admin.login') }}" class="btn btn-tonal btn-sm" style="flex:1;">Login Admin</a>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    let pin = '';
    let submitting = false;
    let lockLeft = {{ (int) $lockSeconds }};

    const form = document.getElementById('pinForm');
    const pinInput = document.getElementById('pinInput');
    const dots = document.querySelectorAll('.pin-dot');
    const keys = document.querySelectorAll('.numpad-key');
    const timerEl = document.getElementById('lockTimer');

    function renderDots() {
        dots.forEach((dot, idx) => {
            dot.classList.toggle('is-filled', idx < pin.length);
            dot.classList.remove('is-error');
        });
    }

    function pushDigit(d) {
        if (submitting || lockLeft > 0 || pin.length >= 4) return;
        pin += String(d);
        if (navigator.vibrate) navigator.vibrate(12);
        renderDots();

        if (pin.length === 4) {
            submitting = true;
            pinInput.value = pin;
            setTimeout(() => form.submit(), 120);
        }
    }

    function popDigit() {
        if (submitting || lockLeft > 0 || pin.length === 0) return;
        pin = pin.slice(0, -1);
        renderDots();
    }

    function clearPin() {
        if (submitting || lockLeft > 0) return;
        pin = '';
        renderDots();
    }

    document.querySelectorAll('[data-digit]').forEach((btn) => {
        btn.addEventListener('click', () => pushDigit(btn.dataset.digit));
    });
    document.getElementById('backspacePinBtn')?.addEventListener('click', popDigit);
    document.getElementById('clearPinBtn')?.addEventListener('click', clearPin);

    // Dukungan keyboard fisik
    document.addEventListener('keydown', (e) => {
        if (e.key >= '0' && e.key <= '9') {
            e.preventDefault();
            pushDigit(e.key);
        } else if (e.key === 'Backspace') {
            e.preventDefault();
            popDigit();
        } else if (e.key === 'Escape') {
            clearPin();
        }
    });

    if (lockLeft > 0 && timerEl) {
        const iv = setInterval(() => {
            lockLeft -= 1;
            if (lockLeft <= 0) {
                clearInterval(iv);
                keys.forEach((k) => k.removeAttribute('disabled'));
                document.getElementById('lockAlert')?.remove();
            } else {
                timerEl.textContent = String(lockLeft);
            }
        }, 1000);
    }
})();
</script>
@endpush
