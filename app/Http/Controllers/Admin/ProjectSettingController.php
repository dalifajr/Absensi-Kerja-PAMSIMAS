<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbsensiKegiatan;
use App\Models\AbsensiPetugas;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\ProjectSetting;
use App\Services\PhotoWatermarkRepairService;
use App\Services\ProjectMetricsService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProjectSettingController extends Controller
{
    public function edit(ProjectMetricsService $metricsService, PhotoWatermarkRepairService $watermarkRepairService): View
    {
        $setting = ProjectSetting::current();

        return view('admin.pengaturan.edit', [
            'setting' => $setting,
            'currentPin' => $setting->getPetugasPin(),
            'totalPenerimaAktif' => PenerimaBantuan::query()->count(),
            'hokBudget' => $metricsService->getHokBudgetSummary(),
            'watermarkInspect' => $watermarkRepairService->inspect($setting),
        ]);
    }

    public function update(Request $request, ProjectMetricsService $metricsService): RedirectResponse
    {
        // Normalisasi input nominal Rupiah bila Admin mengetik pemisah ribuan (titik/koma/spasi)
        $cleanCurrency = static function (mixed $val): mixed {
            if ($val === null || trim((string) $val) === '') {
                return null;
            }
            $digits = preg_replace('/[^\d]/', '', (string) $val);

            return $digits === '' ? null : $digits;
        };

        $request->merge([
            'dana_program_hamp' => $cleanCurrency($request->input('dana_program_hamp')),
            'pagu_dana_hok_manual' => $cleanCurrency($request->input('pagu_dana_hok_manual')),
            'default_upah_hok' => $cleanCurrency($request->input('default_upah_hok')) ?? $request->input('default_upah_hok'),
        ]);

        $danaHampInt = is_numeric($request->input('dana_program_hamp'))
            ? (int) $request->input('dana_program_hamp')
            : 0;

        $validated = $request->validate([
            'nama_proyek' => ['required', 'string', 'max:200'],
            'desa_default' => ['required', 'string', 'max:120'],
            'kecamatan_default' => ['required', 'string', 'max:120'],
            'target_sr' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'target_pipa_meter' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'tanggal_mulai' => ['nullable', 'date'],
            'target_selesai' => [
                'nullable',
                'date',
                Rule::when($request->filled('tanggal_mulai'), ['after_or_equal:tanggal_mulai']),
            ],
            'default_upah_hok' => ['required', 'integer', 'min:0', 'max:100000000'],
            'dana_program_hamp' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            'persen_alokasi_hok' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pagu_dana_hok_manual' => [
                'nullable',
                'integer',
                'min:0',
                'max:1000000000000',
                Rule::when($danaHampInt > 0, ['lte:dana_program_hamp']),
            ],
            'hok_mode' => ['nullable', 'in:per_hari,per_jenis_per_hari'],
            'update_historical_default_hok' => ['nullable', 'boolean'],
            'historical_start_date' => ['nullable', 'date'],
        ], [
            'nama_proyek.required' => 'Nama proyek wajib diisi.',
            'default_upah_hok.required' => 'Tarif HOK default wajib diisi.',
            'tanggal_mulai.date' => 'Format tanggal mulai proyek tidak valid.',
            'target_selesai.date' => 'Format target selesai proyek tidak valid.',
            'target_selesai.after_or_equal' => 'Target selesai harus sama atau setelah tanggal mulai.',
            'persen_alokasi_hok.max' => 'Persentase alokasi HOK maksimal 100%.',
            'pagu_dana_hok_manual.lte' => 'Pagu dana HOK manual tidak boleh melebihi total Dana Program HAMP.',
        ]);

        $tanggalMulai = $request->filled('tanggal_mulai')
            ? Carbon::parse($validated['tanggal_mulai'])->toDateString()
            : null;
        $targetSelesai = $request->filled('target_selesai')
            ? Carbon::parse($validated['target_selesai'])->toDateString()
            : null;

        $setting = ProjectSetting::current();
        $setting->update([
            'nama_proyek' => trim($validated['nama_proyek']),
            'desa_default' => trim($validated['desa_default']),
            'kecamatan_default' => trim($validated['kecamatan_default']),
            'target_sr' => $request->filled('target_sr') ? (int) $validated['target_sr'] : null,
            'target_pipa_meter' => $request->filled('target_pipa_meter') ? (float) $validated['target_pipa_meter'] : null,
            'tanggal_mulai' => $tanggalMulai,
            'target_selesai' => $targetSelesai,
            'default_upah_hok' => (int) $validated['default_upah_hok'],
            'dana_program_hamp' => $request->filled('dana_program_hamp') ? (int) $validated['dana_program_hamp'] : null,
            'persen_alokasi_hok' => $request->filled('persen_alokasi_hok')
                ? round((float) $validated['persen_alokasi_hok'], 2)
                : ($setting->persen_alokasi_hok ?? 25.00),
            'pagu_dana_hok_manual' => $request->filled('pagu_dana_hok_manual') ? (int) $validated['pagu_dana_hok_manual'] : null,
            'hok_mode' => $validated['hok_mode'] ?? $setting->effectiveHokMode(),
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

    public function updateAdminPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'current_password.current_password' => 'Kata sandi saat ini tidak sesuai.',
            'new_password.required' => 'Kata sandi baru wajib diisi.',
            'new_password.min' => 'Kata sandi baru minimal 8 karakter.',
            'new_password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['new_password']),
        ]);

        return redirect()
            ->route('admin.pengaturan.edit')
            ->with('success', 'Kata sandi akun Admin berhasil diperbarui.');
    }

    public function repairWatermarks(Request $request, PhotoWatermarkRepairService $repairService): RedirectResponse
    {
        $validated = $request->validate([
            'scope' => ['required', 'in:affected,merged-sr,all'],
        ]);

        @set_time_limit(300);
        $res = $repairService->repairBatch($validated['scope'], false);

        $msg = sprintf(
            'Perbaikan lokasi & watermark selesai: %d data absensi & %d data penerima dibersihkan, %d dari %d foto diperbarui watermark-nya (backup foto lama tersimpan otomatis).',
            $res['db_absensi_updated'],
            $res['db_penerima_updated'],
            $res['photos_repaired'],
            $res['photos_scanned']
        );

        $redirect = redirect()->route('admin.pengaturan.edit')->with('success', $msg);
        if ($res['photos_failed'] > 0) {
            $redirect->with('warning', "{$res['photos_failed']} foto gagal diproses: " . implode(' | ', array_slice($res['errors'], 0, 3)));
        }

        return $redirect;
    }

    public function resetAllPekerjaan(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'confirm_text' => ['required', 'in:RESET'],
        ], [
            'current_password.required' => 'Kata sandi Admin wajib diisi untuk konfirmasi reset.',
            'current_password.current_password' => 'Kata sandi Admin tidak sesuai.',
            'confirm_text.required' => 'Ketik RESET untuk mengonfirmasi penghapusan seluruh pekerjaan.',
            'confirm_text.in' => 'Teks konfirmasi harus persis bertuliskan RESET (huruf besar).',
        ]);

        // Hapus seluruh file foto fisik pada disk private & public
        $fotoPaths = FotoKegiatan::query()->pluck('file_path')->all();
        foreach ($fotoPaths as $path) {
            Storage::disk('local')->delete($path);
            Storage::disk('public')->delete($path);
        }
        Storage::disk('local')->deleteDirectory('kegiatan');
        Storage::disk('public')->deleteDirectory('kegiatan');

        $deletedCount = 0;

        DB::transaction(function () use (&$deletedCount) {
            $deletedCount = AbsensiKegiatan::query()->count();
            FotoKegiatan::query()->delete();
            AbsensiPetugas::query()->delete();
            AbsensiKegiatan::query()->delete();

            PenerimaBantuan::query()->update([
                'status' => PenerimaBantuan::STATUS_BELUM,
                'tanggal_selesai' => null,
            ]);
        });

        return redirect()
            ->route('admin.pengaturan.edit')
            ->with('success', "Reset selesai: {$deletedCount} catatan pekerjaan beserta seluruh foto dihapus, dan status seluruh penerima manfaat dikembalikan ke Belum.");
    }
}
