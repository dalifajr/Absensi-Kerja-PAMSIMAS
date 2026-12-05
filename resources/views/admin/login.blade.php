@php($showBottomNav = false)
@extends('layouts.app')

@section('title', 'Login Admin - HAMP PAMSIMAS 2026')

@section('content')
<div style="max-width: 440px; margin: 16px auto 0;">
    <section class="card" style="padding: 24px 20px;">
        <h1 class="page-title">Login Admin Proyek</h1>
        <p class="page-subtitle" style="margin-bottom: 18px;">
            Masuk untuk mengelola petugas, penerima manfaat, PIN 4 digit, dan upah HOK.
        </p>

        <form method="POST" action="{{ route('admin.login.submit') }}">
            @csrf

            <div class="form-group">
                <label class="form-label" for="email">Email Admin</label>
                <input
                    id="email"
                    type="email"
                    name="email"
                    value="{{ old('email') }}"
                    class="form-control"
                    autocomplete="username"
                    placeholder="admin@pamsimas.local"
                    required
                    autofocus
                >
            </div>

            <div class="form-group">
                <label class="form-label" for="password">Kata Sandi</label>
                <input
                    id="password"
                    type="password"
                    name="password"
                    class="form-control"
                    autocomplete="current-password"
                    required
                >
            </div>

            <label class="check-card" style="margin-bottom: 16px;">
                <input type="checkbox" name="remember" value="1" {{ old('remember') ? 'checked' : '' }}>
                <span style="font-size:14px; font-weight:600;">Ingat sesi login di perangkat ini</span>
            </label>

            <button type="submit" class="btn btn-primary btn-full">Masuk ke Panel Admin</button>
        </form>

        <div style="margin-top: 16px; text-align: center;">
            <a href="{{ route('petugas.login') }}" style="font-size:14px; font-weight:600;">Masuk sebagai Petugas (PIN 4 Digit)</a>
        </div>
    </section>
</div>
@endsection
