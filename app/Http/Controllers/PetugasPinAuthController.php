<?php

namespace App\Http\Controllers;

use App\Models\ProjectSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class PetugasPinAuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;
    private const DECAY_SECONDS = 300; // 5 menit

    public function showLogin(Request $request): View|RedirectResponse
    {
        $setting = ProjectSetting::current();

        if (
            Auth::check()
            || ($request->session()->get('petugas_pin_authenticated')
                && (int) $request->session()->get('petugas_pin_version') === (int) $setting->pin_version)
        ) {
            return redirect()->route('petugas.absensi.create');
        }

        $throttleKey = $this->throttleKey($request);
        $lockSeconds = RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)
            ? RateLimiter::availableIn($throttleKey)
            : 0;

        return view('petugas.login', [
            'setting' => $setting,
            'lockSeconds' => $lockSeconds,
            'remainingAttempts' => max(0, self::MAX_ATTEMPTS - RateLimiter::attempts($throttleKey)),
        ]);
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $throttleKey = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()
                ->withErrors(['pin' => "Terlalu banyak percobaan PIN salah. Coba lagi dalam {$seconds} detik."])
                ->with('lock_seconds', $seconds);
        }

        $validated = $request->validate([
            'pin' => ['required', 'digits:4'],
        ], [
            'pin.required' => 'Masukkan PIN 4 digit.',
            'pin.digits' => 'PIN harus terdiri dari tepat 4 angka.',
        ]);

        $setting = ProjectSetting::current();

        if (! $setting->verifyPin($validated['pin'])) {
            RateLimiter::hit($throttleKey, self::DECAY_SECONDS);
            $left = max(0, self::MAX_ATTEMPTS - RateLimiter::attempts($throttleKey));
            $msg = $left > 0
                ? "PIN salah. Sisa percobaan: {$left} kali."
                : 'PIN salah. Akses dikunci sementara selama 5 menit.';

            return back()->withErrors(['pin' => $msg]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $request->session()->put([
            'petugas_pin_authenticated' => true,
            'petugas_pin_version' => (int) $setting->pin_version,
        ]);

        $intended = $request->session()->pull('url.intended');
        if ($intended && str_contains($intended, '/petugas')) {
            return redirect()->to($intended)->with('success', 'Berhasil masuk ke Portal Petugas.');
        }

        return redirect()
            ->route('petugas.absensi.create')
            ->with('success', 'Berhasil masuk ke Portal Petugas.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(['petugas_pin_authenticated', 'petugas_pin_version']);

        return redirect()
            ->route('home')
            ->with('success', 'Anda telah keluar dari sesi Petugas.');
    }

    private function throttleKey(Request $request): string
    {
        return 'petugas-pin:' . ($request->ip() ?? 'unknown');
    }
}
