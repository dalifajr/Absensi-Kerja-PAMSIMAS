<?php

namespace Tests\Feature;

use App\Models\AbsensiKegiatan;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\Petugas;
use App\Models\ProjectSetting;
use App\Models\User;
use App\Services\ProjectMetricsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AbsensiAndHokWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_sr_submission_with_less_than_5_photos_still_succeeds_with_soft_warning_and_idempotency(): void
    {
        Storage::fake('local');

        $this->post('/petugas/login', ['pin' => '2026'])->assertRedirect();

        $petugasIds = Petugas::query()->aktif()->pluck('id')->all();
        $penerima = PenerimaBantuan::query()->firstOrFail();
        $idemKey = (string) Str::uuid();

        $payload = [
            'idempotency_key' => $idemKey,
            'tanggal' => '2026-11-20',
            'petugas_ids' => $petugasIds,
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
            'status_sr_hasil' => 'selesai',
            'lokasi_titik' => 'Dusun II RT 04',
            'latitude' => -4.123456,
            'longitude' => 104.234567,
            'detail_kegiatan' => 'Pemasangan pipa dinas, meter air, dan uji alir.',
            'photos' => [
                UploadedFile::fake()->image('foto1.jpg', 800, 600),
                UploadedFile::fake()->image('foto2.jpg', 800, 600),
            ],
        ];

        $response = $this->postJson('/petugas/absensi', $payload);
        $response->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertStringContainsString('2 foto', (string) $response->json('warning'));
        $this->assertSame(1, AbsensiKegiatan::query()->count());

        $penerima->refresh();
        $this->assertSame('selesai', $penerima->status);
        $this->assertSame('Dusun II RT 04', $penerima->lokasi_titik);
        $this->assertNotNull($penerima->tanggal_selesai);

        // Pastikan foto tersimpan di disk private dan dapat diakses petugas yang login PIN
        $foto = FotoKegiatan::query()->firstOrFail();
        Storage::disk('local')->assertExists($foto->file_path);
        $this->get($foto->url())->assertOk();

        // Kirim ulang dengan idempotency_key sama -> tidak boleh buat baris duplikat
        $dupResponse = $this->postJson('/petugas/absensi', $payload);
        $dupResponse->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(1, AbsensiKegiatan::query()->count());

        // Jika status SR diubah kembali ke progres, tanggal_selesai ikut dikosongkan
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-21',
            'petugas_ids' => $petugasIds,
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
            'status_sr_hasil' => 'progres',
            'detail_kegiatan' => 'Perbaikan sambungan meteran.',
        ])->assertOk();

        $penerima->refresh();
        $this->assertSame('progres', $penerima->status);
        $this->assertNull($penerima->tanggal_selesai);

        // Setelah logout PIN, tamu publik TIDAK boleh mengakses foto /media/{path}
        $this->post('/petugas/logout')->assertRedirect('/');
        $this->get($foto->url())->assertRedirect('/petugas/login');
    }

    public function test_hok_counts_unique_dates_and_historical_checkbox_respects_custom_vs_default_rates(): void
    {
        $admin = User::query()->where('email', 'admin@pamsimas.local')->firstOrFail();
        $this->actingAs($admin);

        $tukang = Petugas::query()->whereNotNull('upah_hok_khusus')->firstOrFail(); // 130.000 khusus
        $pekerja = Petugas::query()->whereNull('upah_hok_khusus')->firstOrFail();   // 100.000 default
        $p1 = PenerimaBantuan::query()->firstOrFail();
        $p2 = PenerimaBantuan::query()->skip(1)->firstOrFail();

        // 2 kegiatan pada TANGGAL SAMA (2026-11-10) -> tetap harus dihitung 1 HOK per petugas
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-10',
            'petugas_ids' => [$tukang->id, $pekerja->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $p1->id,
            'status_sr_hasil' => 'selesai',
            'detail_kegiatan' => 'SR pertama pagi.',
        ])->assertOk();

        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-10',
            'petugas_ids' => [$tukang->id, $pekerja->id],
            'jenis_pekerjaan' => 'pipa',
            'panjang_pipa_meter' => 85.5,
            'detail_kegiatan' => 'Pasang pipa sore.',
        ])->assertOk();

        // 1 kegiatan di hari berikutnya (2026-11-12) -> total menjadi 2 HOK per petugas
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-12',
            'petugas_ids' => [$tukang->id, $pekerja->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $p2->id,
            'status_sr_hasil' => 'selesai',
            'detail_kegiatan' => 'SR kedua selesai.',
        ])->assertOk();

        $metricsService = app(ProjectMetricsService::class);
        $rekapAwal = $metricsService->getHokRecap('2026-11-01', '2026-11-30');

        $rowTukang = $rekapAwal['rows']->firstWhere('petugas.id', $tukang->id);
        $rowPekerja = $rekapAwal['rows']->firstWhere('petugas.id', $pekerja->id);

        $this->assertSame(2, $rowTukang['jumlah_hok']);
        $this->assertSame(3, $rowTukang['jumlah_kegiatan']);
        $this->assertSame(260000, $rowTukang['estimasi_upah']); // 2 x 130.000

        $this->assertSame(2, $rowPekerja['jumlah_hok']);
        $this->assertSame(200000, $rowPekerja['estimasi_upah']); // 2 x 100.000

        // Admin ubah tarif default menjadi 110.000 TANPA centang historis -> histori tetap 200.000
        $setting = ProjectSetting::current();
        $this->put('/admin/pengaturan', [
            'nama_proyek' => $setting->nama_proyek,
            'desa_default' => $setting->desa_default,
            'kecamatan_default' => $setting->kecamatan_default,
            'default_upah_hok' => 110000,
        ])->assertRedirect('/admin/pengaturan');

        $rekapSetelahTanpaCentang = $metricsService->getHokRecap('2026-11-01', '2026-11-30');
        $this->assertSame(200000, $rekapSetelahTanpaCentang['rows']->firstWhere('petugas.id', $pekerja->id)['estimasi_upah']);

        // Admin ubah tarif default menjadi 120.000 DENGAN centang historis mulai 2026-11-12
        // -> Pekerja tanggal 10 tetap 100.000, tanggal 12 menjadi 120.000 (total 220.000)
        // -> Tukang (tarif khusus) TIDAK terpengaruh (tetap 260.000)
        $this->put('/admin/pengaturan', [
            'nama_proyek' => $setting->nama_proyek,
            'desa_default' => $setting->desa_default,
            'kecamatan_default' => $setting->kecamatan_default,
            'default_upah_hok' => 120000,
            'update_historical_default_hok' => '1',
            'historical_start_date' => '2026-11-12',
        ])->assertRedirect('/admin/pengaturan');

        $rekapSetelahCentang = $metricsService->getHokRecap('2026-11-01', '2026-11-30');
        $this->assertSame(220000, $rekapSetelahCentang['rows']->firstWhere('petugas.id', $pekerja->id)['estimasi_upah']);
        $this->assertSame(260000, $rekapSetelahCentang['rows']->firstWhere('petugas.id', $tukang->id)['estimasi_upah']);

        // Pastikan auto-swap tanggal bekerja saat start_date > end_date
        $rekapTerbalik = $metricsService->getHokRecap('2026-11-30', '2026-11-01');
        $this->assertSame('2026-11-01', $rekapTerbalik['start_date']);
        $this->assertSame('2026-11-30', $rekapTerbalik['end_date']);
        $this->assertSame(220000, $rekapTerbalik['rows']->firstWhere('petugas.id', $pekerja->id)['estimasi_upah']);

        // Pastikan Rekap HOK Admin, Export CSV HOK & Export CSV Progres SR bekerja
        $this->get('/admin/rekap-hok?start_date=2026-11-01&end_date=2026-11-30')->assertOk();
        $this->get('/admin/rekap-hok/export?start_date=2026-11-01&end_date=2026-11-30')->assertOk();
        $this->get('/admin/penerima/export')->assertOk();
    }
}
