<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PenerimaBantuan;
use App\Models\ProjectSetting;
use App\Services\ProjectMetricsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectSettingController extends Controller
{
    public function edit(): View
    {
        $setting = ProjectSetting::current();

        return view('admin.pengaturan.edit', [
            'setting' => $setting,
            'currentPin' => $setting->getPetugasPin(),
            'totalPenerimaAktif' => PenerimaBantuan::query()->count(),
        ]);
    }

    public function update(Request $request, ProjectMetricsService $metricsService): RedirectResponse
    {
        $validated = $request->validate([
            'nama_proyek' => ['required', 'string', 'max:200'],
            'desa_default' => ['required', 'string', 'max:120'],
            'kecamatan_default' => ['required', 'string', 'max:120'],
            'target_sr' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'target_pipa_meter' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'tanggal_mulai' => ['nullable', 'date'],
            'target_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'default_upah_hok' => ['required', 'integer', 'min:0', 'max:100000000'],
            'update_historical_default_hok' => ['nullable', 'boolean'],
            'historical_start_date' => ['nullable', 'date'],
        ], [
            'nama_proyek.required' => 'Nama proyek wajib diisi.',
            'default_upah_hok.required' => 'Tarif HOK default wajib diisi.',
            'target_selesai.after_or_equal' => 'Target selesai harus sama atau setelah tanggal mulai.',
        ]);

        $setting = ProjectSetting::current();
        $setting->update([
            'nama_proyek' => trim($validated['nama_proyek']),
            'desa_default' => trim($validated['desa_default']),
            'kecamatan_default' => trim($validated['kecamatan_default']),
            'target_sr' => $validated['target_sr'] ?? null,
            'target_pipa_meter' => $validated['target_pipa_meter'] ?? null,
            'tanggal_mulai' => $validated['tanggal_mulai'] ?? null,
            'target_selesai' => $validated['target_selesai'] ?? null,
            'default_upah_hok' => (int) $validated['default_upah_hok'],
        ]);

        $message = 'Pengaturan proyek dan tarif HOK berhasil disimpan.';

        if ($request->boolean('update_historical_default_hok')) {
            $updated = $metricsService->updateHistoricalDefaultHok(
                (int) $validated['default_upah_hok'],
                $validated['historical_start_date'] ?? null
            );
            $scope = ! empty($validated['historical_start_date'])
                ? ' mulai ' . $validated['historical_start_date']
                : ' untuk seluruh periode';
            $message .= " {$updated} catatan HOK historis (yang memakai tarif default) diperbarui{$scope}.";
        }

        return redirect()
            ->route('admin.pengaturan.edit')
            ->with('success', $message);
    }

    public function updatePin(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'petugas_pin' => ['required', 'digits:4'],
        ], [
            'petugas_pin.required' => 'PIN 4 digit wajib diisi.',
            'petugas_pin.digits' => 'PIN harus berupa tepat 4 angka (0-9).',
        ]);

        $setting = ProjectSetting::current();
        $setting->rotatePin($validated['petugas_pin']);

        return redirect()
            ->route('admin.pengaturan.edit')
            ->with('success', "PIN Petugas berhasil diubah ke {$validated['petugas_pin']}. Semua sesi petugas dengan PIN lama otomatis keluar.");
    }
}
