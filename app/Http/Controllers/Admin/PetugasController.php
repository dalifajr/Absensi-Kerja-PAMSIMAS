<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Petugas;
use App\Models\ProjectSetting;
use App\Services\ProjectMetricsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PetugasController extends Controller
{
    public function index(): View
    {
        $setting = ProjectSetting::current();
        $petugasList = Petugas::query()
            ->withCount('catatanKehadiran')
            ->orderByDesc('is_active')
            ->orderBy('nama')
            ->get();

        return view('admin.petugas.index', [
            'setting' => $setting,
            'petugasList' => $petugasList,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'jabatan' => ['nullable', 'string', 'max:100'],
            'no_hp' => ['nullable', 'string', 'max:30'],
            'upah_hok_khusus' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ], [
            'nama.required' => 'Nama petugas wajib diisi.',
        ]);

        Petugas::query()->create([
            'nama' => trim($validated['nama']),
            'jabatan' => $validated['jabatan'] ? trim($validated['jabatan']) : null,
            'no_hp' => $validated['no_hp'] ? trim($validated['no_hp']) : null,
            'upah_hok_khusus' => $validated['upah_hok_khusus'] !== null && $validated['upah_hok_khusus'] !== ''
                ? (int) $validated['upah_hok_khusus']
                : null,
            'is_active' => true,
        ]);

        return redirect()
            ->route('admin.petugas.index')
            ->with('success', 'Petugas baru berhasil ditambahkan.');
    }

    public function update(Request $request, Petugas $petuga, ProjectMetricsService $metricsService): RedirectResponse
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'jabatan' => ['nullable', 'string', 'max:100'],
            'no_hp' => ['nullable', 'string', 'max:30'],
            'upah_hok_khusus' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'is_active' => ['nullable', 'boolean'],
            'update_historical_hok' => ['nullable', 'boolean'],
            'historical_start_date' => ['nullable', 'date'],
        ]);

        $petuga->update([
            'nama' => trim($validated['nama']),
            'jabatan' => $validated['jabatan'] ? trim($validated['jabatan']) : null,
            'no_hp' => $validated['no_hp'] ? trim($validated['no_hp']) : null,
            'upah_hok_khusus' => array_key_exists('upah_hok_khusus', $validated) && $validated['upah_hok_khusus'] !== null
                ? (int) $validated['upah_hok_khusus']
                : null,
            'is_active' => $request->boolean('is_active'),
        ]);

        $message = "Data petugas {$petuga->nama} berhasil diperbarui.";

        if ($request->boolean('update_historical_hok')) {
            $setting = ProjectSetting::current();
            $updatedCount = $metricsService->updateHistoricalPetugasHok(
                $petuga,
                $petuga->effectiveUpahHok($setting),
                $petuga->usesDefaultTarif(),
                $validated['historical_start_date'] ?? null
            );
            $scopeText = ! empty($validated['historical_start_date'])
                ? ' mulai ' . $validated['historical_start_date']
                : ' untuk seluruh periode';
            $message .= " {$updatedCount} catatan HOK historis diperbarui{$scopeText}.";
        }

        return redirect()
            ->route('admin.petugas.index')
            ->with('success', $message);
    }

    public function destroy(Petugas $petuga): RedirectResponse
    {
        if ($petuga->catatanKehadiran()->exists()) {
            $petuga->update(['is_active' => false]);

            return redirect()
                ->route('admin.petugas.index')
                ->with('warning', "Petugas {$petuga->nama} sudah memiliki riwayat absensi sehingga dinonaktifkan (bukan dihapus permanen) agar rekap HOK tetap aman.");
        }

        $nama = $petuga->nama;
        $petuga->delete();

        return redirect()
            ->route('admin.petugas.index')
            ->with('success', "Petugas {$nama} berhasil dihapus.");
    }
}
