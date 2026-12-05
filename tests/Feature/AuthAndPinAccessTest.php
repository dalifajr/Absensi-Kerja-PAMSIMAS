<?php

namespace Tests\Feature;

use App\Models\ProjectSetting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndPinAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_guest_home_redirects_to_pin_login_without_dashboard_and_shows_after_login(): void
    {
        // Halaman awal aplikasi untuk tamu wajib langsung mengarah ke login PIN tanpa membocorkan dashboard
        $response = $this->get('/');
        $response->assertRedirect('/petugas/login');

        $loginPage = $this->get('/petugas/login');
        $loginPage->assertOk()
            ->assertSee('Masuk Petugas Lapangan')
            ->assertSee('Login Admin')
            ->assertDontSee('Realisasi Sambungan Rumah (SR)')
            ->assertDontSee('Estimasi Pekerjaan Selesai');

        // Setelah login PIN, barulah halaman awal (/) menampilkan Ringkasan Progres Proyek & tombol Bagikan ke Auditor
        $this->post('/petugas/login', ['pin' => '2026'])->assertRedirect('/');
        $this->get('/')
            ->assertOk()
            ->assertSee('Realisasi Sambungan Rumah (SR)')
            ->assertSee('Estimasi Pekerjaan Selesai')
            ->assertSee('Bagikan ke Auditor');
    }

    public function test_guest_cannot_access_petugas_portal_or_admin_panel(): void
    {
        $this->get('/petugas/absensi/buat')->assertRedirect('/petugas/login');
        $this->get('/petugas/daftar')->assertRedirect('/petugas/login');
        $this->get('/petugas/rekap')->assertRedirect('/petugas/login');
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/rekap-hok')->assertRedirect('/admin/login');
    }

    public function test_petugas_can_login_with_4_digit_pin_and_auto_logout_when_admin_changes_pin(): void
    {
        // Login PIN benar (2026) -> langsung diarahkan ke Dashboard (Beranda)
        $response = $this->post('/petugas/login', ['pin' => '2026']);
        $response->assertRedirect('/');

        // Mengakses /petugas/login saat sudah terautentikasi juga diarahkan ke Dashboard
        $this->get('/petugas/login')->assertRedirect('/');

        // Akses portal berhasil
        $this->get('/petugas/absensi/buat')->assertOk();
        $this->get('/petugas/daftar')->assertOk();
        $this->get('/petugas/rekap')->assertOk();

        // Admin mengganti PIN -> pin_version naik -> sesi lama wajib ter-logout otomatis
        $setting = ProjectSetting::current();
        $setting->rotatePin('7788');

        $this->get('/petugas/daftar')
            ->assertRedirect('/petugas/login')
            ->assertSessionHas('warning');

        // Permintaan AJAX/JSON saat PIN sudah diganti WAJIB mengembalikan 401 JSON (bukan 302 HTML silent-fail!)
        $this->postJson('/petugas/absensi', [])
            ->assertStatus(401)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('code', 'SESSION_EXPIRED');

        // Login ulang dengan PIN baru berhasil dan kembali ke halaman tujuan sebelumnya (/petugas/daftar)
        $this->post('/petugas/login', ['pin' => '7788'])
            ->assertRedirect('/petugas/daftar');
        $this->get('/petugas/daftar')->assertOk();
    }

    public function test_pin_login_is_rate_limited_after_5_failed_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/petugas/login', ['pin' => '9999'])->assertSessionHasErrors('pin');
        }

        // Percobaan ke-6 diblokir bahkan jika memakai PIN yang benar
        $this->post('/petugas/login', ['pin' => '2026'])
            ->assertSessionHasErrors('pin');
    }

    public function test_admin_can_login_and_change_petugas_pin(): void
    {
        $admin = User::query()->firstOrFail();
        $admin->update(['password' => \Illuminate\Support\Facades\Hash::make('TestAdminPass2026!')]);

        $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'TestAdminPass2026!',
        ])->assertRedirect('/admin');

        $this->get('/admin')->assertOk();

        $this->post('/admin/pengaturan/pin', ['petugas_pin' => '4321'])
            ->assertRedirect('/admin/pengaturan');

        $this->assertTrue(ProjectSetting::current()->verifyPin('4321'));
        $this->assertSame(2, ProjectSetting::current()->pin_version);

        // Admin dapat mengganti kata sandi akunnya via menu Pengaturan
        $this->post('/admin/pengaturan/password', [
            'current_password' => 'TestAdminPass2026!',
            'new_password' => 'PasswordBaru2026!',
            'new_password_confirmation' => 'PasswordBaru2026!',
        ])->assertRedirect('/admin/pengaturan');

        $this->post('/admin/logout')->assertRedirect('/petugas/login');
        $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'PasswordBaru2026!',
        ])->assertRedirect('/admin');
    }

    public function test_admin_can_update_target_selesai_with_or_without_tanggal_mulai(): void
    {
        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $setting = ProjectSetting::current();

        // 1. Ubah Target Selesai ketika Tanggal Mulai kosong -> harus tersimpan tanpa error validasi
        $this->put('/admin/pengaturan', [
            'nama_proyek' => $setting->nama_proyek,
            'desa_default' => $setting->desa_default,
            'kecamatan_default' => $setting->kecamatan_default,
            'target_sr' => 86,
            'target_pipa_meter' => 1250.75,
            'tanggal_mulai' => '',
            'target_selesai' => '2026-12-31',
            'default_upah_hok' => 105500,
        ])->assertRedirect('/admin/pengaturan')->assertSessionHasNoErrors();

        $fresh = ProjectSetting::current();
        $this->assertNull($fresh->tanggal_mulai);
        $this->assertSame('2026-12-31', $fresh->target_selesai?->toDateString());
        $this->assertSame(105500, $fresh->default_upah_hok);

        // Pastikan tampilan Dashboard langsung merefleksikan Target Selesai baru
        $this->get('/')
            ->assertOk()
            ->assertSee($fresh->target_selesai->translatedFormat('d M Y'));

        // 2. Ubah Target Selesai dengan Tanggal Mulai terisi -> tersimpan akurat
        $this->put('/admin/pengaturan', [
            'nama_proyek' => $setting->nama_proyek,
            'desa_default' => $setting->desa_default,
            'kecamatan_default' => $setting->kecamatan_default,
            'tanggal_mulai' => '2026-11-01',
            'target_selesai' => '2027-01-15',
            'default_upah_hok' => 100000,
        ])->assertRedirect('/admin/pengaturan')->assertSessionHasNoErrors();

        $fresh2 = ProjectSetting::current();
        $this->assertSame('2026-11-01', $fresh2->tanggal_mulai?->toDateString());
        $this->assertSame('2027-01-15', $fresh2->target_selesai?->toDateString());

        $this->get('/')
            ->assertOk()
            ->assertSee($fresh2->target_selesai->translatedFormat('d M Y'));

        // 3. Target Selesai lebih awal dari Tanggal Mulai -> tetap ditolak validasi
        $this->put('/admin/pengaturan', [
            'nama_proyek' => $setting->nama_proyek,
            'desa_default' => $setting->desa_default,
            'kecamatan_default' => $setting->kecamatan_default,
            'tanggal_mulai' => '2026-11-10',
            'target_selesai' => '2026-11-01',
            'default_upah_hok' => 100000,
        ])->assertSessionHasErrors('target_selesai');
    }
}
