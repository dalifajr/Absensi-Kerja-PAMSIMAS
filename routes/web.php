<?php

use App\Http\Controllers\Admin\AbsensiModerationController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\ExportPekerjaanController;
use App\Http\Controllers\Admin\PenerimaBantuanController;
use App\Http\Controllers\Admin\PetugasController;
use App\Http\Controllers\Admin\ProjectSettingController;
use App\Http\Controllers\Admin\RekapHokController;
use App\Http\Controllers\AuditorReportController;
use App\Http\Controllers\Petugas\AbsensiController;
use App\Http\Controllers\Petugas\AuditorShareController;
use App\Http\Controllers\Petugas\GeocodeController;
use App\Http\Controllers\Petugas\PekerjaanPenerimaController;
use App\Http\Controllers\Petugas\RekapPetugasController;
use App\Http\Controllers\PetugasPinAuthController;
use App\Http\Controllers\PublicDashboardController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

// Halaman Awal Aplikasi: Wajib Login PIN Petugas (atau Login Admin) sebelum menampilkan Dashboard
Route::get('/', [PublicDashboardController::class, 'index'])
    ->middleware('petugas.pin')
    ->name('home');

// Laporan Khusus Auditor via Tautan Bertoken (Terisolasi: Hanya Pekerjaan & Foto, Tanpa Absen/Petugas/HOK)
Route::prefix('audit/{token}')->name('auditor.')->group(function () {
    Route::get('/', [AuditorReportController::class, 'show'])->name('report');
    Route::get('/penerima/{penerima}', [AuditorReportController::class, 'showPenerima'])->name('penerima.show');
    Route::get('/foto/{foto}', [AuditorReportController::class, 'showFoto'])->name('foto.show');
    Route::get('/pdf-progres-sr', [AuditorReportController::class, 'exportSrPdf'])->name('pdf-sr');
});

// Penyajian foto dokumentasi terproteksi PIN Petugas / Login Admin (disimpan di disk private)
Route::get('/media/{path}', function (string $path) {
    $cleanPath = ltrim(str_replace(['..', '\\'], ['', '/'], $path), '/');
    abort_unless(str_starts_with($cleanPath, 'kegiatan/'), 404);

    foreach (['local', 'public'] as $disk) {
        if (Storage::disk($disk)->exists($cleanPath)) {
            return Storage::disk($disk)->response($cleanPath, null, [
                'Cache-Control' => 'private, max-age=3600',
            ]);
        }
    }

    abort(404);
})->middleware('petugas.pin')->where('path', '.*')->name('media.show');

// Login & Logout Petugas Absen (PIN 4 Digit)
Route::prefix('petugas')->name('petugas.')->group(function () {
    Route::get('/login', [PetugasPinAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [PetugasPinAuthController::class, 'authenticate'])->name('login.submit');
    Route::post('/logout', [PetugasPinAuthController::class, 'logout'])->name('logout');

    // Portal Petugas (Terproteksi PIN 4 Digit atau Login Admin)
    Route::middleware('petugas.pin')->group(function () {
        Route::get('/absensi/buat', [AbsensiController::class, 'create'])->name('absensi.create');
        Route::post('/absensi', [AbsensiController::class, 'store'])->name('absensi.store');
        Route::get('/absensi/{absensi}/lanjutkan', [AbsensiController::class, 'resume'])->name('absensi.resume');
        Route::post('/absensi/{absensi}/lanjutkan', [AbsensiController::class, 'appendProgress'])->name('absensi.append');
        Route::post('/absensi/{absensi}/selesai', [AbsensiController::class, 'markDoneToday'])->name('absensi.selesai');
        Route::post('/absensi/{absensi}/buka-kembali', [AbsensiController::class, 'reopenToday'])->name('absensi.reopen');
        Route::delete('/absensi/{absensi}/foto/{foto}', [AbsensiController::class, 'destroyActivePhoto'])->name('absensi.foto.destroy');
        Route::get('/geocode/reverse', [GeocodeController::class, 'reverse'])->name('geocode.reverse');

        // Menu Gabungan: Daftar Pekerjaan & List Penerima Bantuan
        Route::get('/daftar', [PekerjaanPenerimaController::class, 'index'])->name('daftar');
        Route::get('/penerima/{penerima}', [PekerjaanPenerimaController::class, 'showPenerima'])->name('penerima.show');

        // Rekap Absensi (HOK Petugas) + PDF
        Route::get('/rekap', [RekapPetugasController::class, 'index'])->name('rekap');
        Route::get('/rekap/pdf', [RekapPetugasController::class, 'exportPdf'])->name('rekap.pdf');

        // Bagikan Dokumentasi Pekerjaan ke Auditor (Dapat diakses Petugas PIN & Admin)
        Route::get('/bagikan-auditor', [AuditorShareController::class, 'index'])->name('auditor-share.index');
        Route::post('/bagikan-auditor', [AuditorShareController::class, 'store'])->name('auditor-share.store');
        Route::post('/bagikan-auditor/{shareLink}/nonaktifkan', [AuditorShareController::class, 'revoke'])->name('auditor-share.revoke');
    });
});

// Panel Admin (Email + Password)
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'authenticate'])->name('login.submit');

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

        // Kelola Petugas + Tarif HOK Khusus
        Route::get('/petugas', [PetugasController::class, 'index'])->name('petugas.index');
        Route::post('/petugas', [PetugasController::class, 'store'])->name('petugas.store');
        Route::put('/petugas/{petuga}', [PetugasController::class, 'update'])->name('petugas.update');
        Route::delete('/petugas/{petuga}', [PetugasController::class, 'destroy'])->name('petugas.destroy');

        // Kelola Penerima Bantuan + Import PDF + Export CSV & PDF Progres SR
        Route::get('/penerima', [PenerimaBantuanController::class, 'index'])->name('penerima.index');
        Route::get('/penerima/export', [PenerimaBantuanController::class, 'exportCsv'])->name('penerima.export');
        Route::get('/penerima/pdf', [PenerimaBantuanController::class, 'exportPdf'])->name('penerima.pdf');
        Route::post('/penerima', [PenerimaBantuanController::class, 'store'])->name('penerima.store');
        Route::put('/penerima/{penerima}', [PenerimaBantuanController::class, 'update'])->name('penerima.update');
        Route::delete('/penerima/{penerima}', [PenerimaBantuanController::class, 'destroy'])->name('penerima.destroy');

        Route::get('/penerima/import', [PenerimaBantuanController::class, 'showImport'])->name('penerima.import');
        Route::post('/penerima/import/preview', [PenerimaBantuanController::class, 'previewImport'])->name('penerima.import.preview');
        Route::post('/penerima/import/commit', [PenerimaBantuanController::class, 'commitImport'])->name('penerima.import.commit');

        // Pengaturan Proyek, Target, Tarif HOK Default, PIN 4 Digit & Password Admin
        Route::get('/pengaturan', [ProjectSettingController::class, 'edit'])->name('pengaturan.edit');
        Route::put('/pengaturan', [ProjectSettingController::class, 'update'])->name('pengaturan.update');
        Route::post('/pengaturan/pin', [ProjectSettingController::class, 'updatePin'])->name('pengaturan.pin');
        Route::post('/pengaturan/password', [ProjectSettingController::class, 'updateAdminPassword'])->name('pengaturan.password');
        Route::post('/pengaturan/perbaiki-watermark', [ProjectSettingController::class, 'repairWatermarks'])->name('pengaturan.repair-watermarks');
        Route::post('/pengaturan/reset-pekerjaan', [ProjectSettingController::class, 'resetAllPekerjaan'])->name('pengaturan.reset-pekerjaan');

        // Rekap HOK & Estimasi Pembayaran Upah (PDF)
        Route::get('/rekap-hok', [RekapHokController::class, 'index'])->name('rekap-hok.index');
        Route::get('/rekap-hok/pdf', [RekapHokController::class, 'exportPdf'])->name('rekap-hok.pdf');

        // Ekspor Seluruh Pekerjaan & Foto Terkelompok per Penerima (ZIP)
        Route::get('/ekspor-pekerjaan', [ExportPekerjaanController::class, 'downloadZip'])->name('ekspor-pekerjaan');

        // Moderasi & Edit Log Absensi & Foto
        Route::get('/absensi', [AbsensiModerationController::class, 'index'])->name('absensi.index');
        Route::post('/absensi/tutup-sesi-lama', [AbsensiModerationController::class, 'closeStaleSessions'])->name('absensi.close-stale');
        Route::get('/absensi/{absensi}/edit', [AbsensiModerationController::class, 'edit'])->name('absensi.edit');
        Route::put('/absensi/{absensi}', [AbsensiModerationController::class, 'update'])->name('absensi.update');
        Route::post('/absensi/{absensi}/perbaiki-watermark', [AbsensiModerationController::class, 'repairWatermarks'])->name('absensi.repair-watermarks');
        Route::delete('/absensi/{absensi}', [AbsensiModerationController::class, 'destroy'])->name('absensi.destroy');
        Route::delete('/foto/{foto}', [AbsensiModerationController::class, 'destroyFoto'])->name('foto.destroy');
    });
});
