<?php

namespace Tests\Feature;

use App\Models\PenerimaBantuan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AllViewsRenderCleanlyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_all_public_petugas_and_admin_pages_render_without_errors(): void
    {
        // 1. Halaman Awal Wajib Login PIN (tamu diarahkan ke /petugas/login)
        $this->get('/')->assertRedirect('/petugas/login');
        $this->get('/petugas/login')->assertOk()->assertSee('viewport-fit=cover')->assertSee('app-m3.css')->assertSee('numpad-grid');
        $this->get('/admin/login')->assertOk()->assertSee('Login Admin Proyek');

        // 2. Portal Petugas (Login via PIN)
        $this->post('/petugas/login', ['pin' => '2026'])->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Realisasi Sambungan Rumah (SR)');
        $penerima = PenerimaBantuan::query()->firstOrFail();

        $this->get('/petugas/absensi/buat')->assertOk()->assertSee('Ambil dari Kamera')->assertSee('Pilih dari Galeri');
        $this->get('/petugas/daftar?tab=penerima')->assertOk()->assertSee('Halaman <strong>1</strong>', false);
        $this->get('/petugas/daftar?tab=pekerjaan')->assertOk();
        $this->get("/petugas/penerima/{$penerima->id}")->assertOk()->assertSee($penerima->nama);
        $this->get('/petugas/rekap')->assertOk()->assertDontSee('Estimasi Dibayarkan');

        // 3. Panel Admin
        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $this->get('/admin')->assertOk()->assertSee('Ringkasan Admin');
        $this->get('/admin/petugas')->assertOk()->assertSee('Perbarui juga nilai HOK');
        $this->get('/admin/penerima')->assertOk()->assertSee('Supari')->assertSee('Halaman <strong>1</strong>', false);
        $this->get('/admin/penerima/import')->assertOk()->assertSee('Import Penerima dari File PDF');
        $this->get('/admin/pengaturan')->assertOk()->assertSee('PIN 4 Digit Petugas Lapangan');
        $this->get('/admin/rekap-hok')->assertOk()->assertSee('Rekap HOK');
        $this->get('/admin/absensi')->assertOk()->assertSee('Moderasi Log Absensi');
    }

    public function test_admin_can_preview_pdf_import_with_non_mbr_skipped(): void
    {
        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $pdfPath = base_path('Hasil Verifikasi Tanjung Makmur Kades baru.pdf');
        $uploaded = new UploadedFile($pdfPath, 'verifikasi.pdf', 'application/pdf', null, true);

        $this->post('/admin/penerima/import/preview', [
            'pdf_file' => $uploaded,
        ])->assertRedirect('/admin/penerima/import');

        $this->get('/admin/penerima/import')
            ->assertOk()
            ->assertSee('86')
            ->assertSee('14')
            ->assertSee('Supari');
    }
}
