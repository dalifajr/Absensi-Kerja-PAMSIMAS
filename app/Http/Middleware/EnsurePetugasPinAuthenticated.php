<?php

namespace App\Http\Middleware;

use App\Models\AbsensiKegiatan;
use App\Models\ProjectSetting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePetugasPinAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        // Admin yang sudah login otomatis memiliki akses penuh ke portal petugas
        if (Auth::check()) {
            if ($request->isMethod('GET')) {
                AbsensiKegiatan::autoCloseExpiredSessionsThrottled();
            }

            return $next($request);
        }

        $setting = ProjectSetting::current();
        $authenticated = (bool) $request->session()->get('petugas_pin_authenticated', false);
        $sessionVersion = (int) $request->session()->get('petugas_pin_version', 0);

        if ($authenticated && $sessionVersion === (int) $setting->pin_version) {
            if ($request->isMethod('GET')) {
                AbsensiKegiatan::autoCloseExpiredSessionsThrottled();
            }

            return $next($request);
        }

        $message = null;
        if ($authenticated && $sessionVersion !== (int) $setting->pin_version) {
            $request->session()->forget(['petugas_pin_authenticated', 'petugas_pin_version']);
            $message = 'PIN petugas telah diperbarui oleh Admin. Silakan masukkan PIN 4 digit terbaru.';
        }

        // Pada permintaan AJAX/JSON (mis. upload foto di create/resume), wajib kembalikan 401 JSON — BUKAN 302 HTML!
        if ($request->expectsJson()) {
            return response()->json([
                'ok' => false,
                'code' => 'SESSION_EXPIRED',
                'message' => $message ?? 'Sesi PIN petugas telah berakhir. Silakan masuk ulang menggunakan PIN 4 digit.',
                'login_url' => route('petugas.login'),
            ], 401);
        }

        $request->session()->put('url.intended', $request->fullUrl());

        return redirect()
            ->route('petugas.login')
            ->with('warning', $message);
    }
}
