<?php

namespace Tests\Feature;

use App\Models\AbsensiKegiatan;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\Petugas;
use App\Models\ProjectSetting;
use App\Models\User;
use App\Services\CsvExportHelper;
use App\Services\ProjectMetricsService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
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
            'tahap_pekerjaan' => 'Titik nol',
            'penerima_bantuan_id' => $penerima->id,
            'lokasi_titik' => 'Dusun II RT 04',
            'latitude' => -4.123456,
            'longitude' => 104.234567,
            'detail_kegiatan' => 'Pemasangan awal titik nol dan klem.',
            'photos' => [
                UploadedFile::fake()->image('foto1.jpg', 800, 600),
                UploadedFile::fake()->image('foto2.jpg', 800, 600),
            ],
            'photo_stages' => [
                'Titik nol',
                'Pemasangan klem seadel',
            ],
        ];

        $response = $this->postJson('/petugas/absensi', $payload);
        $response->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertStringContainsString('2 foto', (string) $response->json('warning'));
        $this->assertSame(1, AbsensiKegiatan::query()->count());

        // Belum ada tahap 'Serah Terima' -> status otomatis 'progres', tanggal_selesai null, progres 2/6 = 33%
        $penerima->refresh();
        $this->assertSame('progres', $penerima->status);
        $this->assertSame('Dusun II RT 04', $penerima->lokasi_titik);
        $this->assertNull($penerima->tanggal_selesai);
        $this->assertSame(2, $penerima->srProgress()['completed_count']);
        $this->assertSame(33, $penerima->srProgress()['percent']);

        // Pastikan foto tersimpan di disk private dengan label tahap masing-masing
        $fotos = FotoKegiatan::query()->orderBy('id')->get();
        $this->assertCount(2, $fotos);
        $this->assertSame('Titik nol', $fotos[0]->tahap_pekerjaan);
        $this->assertSame('Pemasangan klem seadel', $fotos[1]->tahap_pekerjaan);
        $foto = $fotos[0];
        Storage::disk('local')->assertExists($foto->file_path);
        $this->get($foto->url())->assertOk();

        // Kirim ulang dengan idempotency_key sama -> tidak boleh buat baris duplikat
        $dupResponse = $this->postJson('/petugas/absensi', $payload);
        $dupResponse->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(1, AbsensiKegiatan::query()->count());

        // Upload banyak foto pada tahap sama ('Titik nol') tidak boleh menggelembungkan persentase (tetap 33%)
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-21',
            'petugas_ids' => $petugasIds,
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
            'photos' => [
                UploadedFile::fake()->image('foto3.jpg', 800, 600),
                UploadedFile::fake()->image('foto4.jpg', 800, 600),
            ],
            'photo_stages' => ['Titik nol', 'Titik nol'],
        ])->assertOk();

        $penerima->refresh();
        $this->assertSame('progres', $penerima->status);
        $this->assertSame(33, $penerima->srProgress()['percent']);

        // Kirim Serah Terima SEBELUM tahap 1-5 lengkap -> HARUS DITOLAK (422)!
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-22',
            'petugas_ids' => $petugasIds,
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
            'photos' => [UploadedFile::fake()->image('st_early.jpg', 800, 600)],
            'photo_stages' => ['Serah Terima'],
        ])->assertUnprocessable()->assertJsonValidationErrors('photo_stages');

        // Kirim tanpa foto sama sekali (0 foto) -> HARUS DITOLAK (422)!
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-22',
            'petugas_ids' => $petugasIds,
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('photos');

        // 1x submit menyelesaikan 4 tahap sisanya sekaligus termasuk 'Serah Terima' -> otomatis 100% & status 'selesai'!
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-22',
            'petugas_ids' => $petugasIds,
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
            'photos' => [
                UploadedFile::fake()->image('f5.jpg', 800, 600),
                UploadedFile::fake()->image('f6.jpg', 800, 600),
                UploadedFile::fake()->image('f7.jpg', 800, 600),
                UploadedFile::fake()->image('f8.jpg', 800, 600),
            ],
            'photo_stages' => [
                'Penggalian pipa SR',
                'Pemasangan rangkaian SR',
                'Pengecoran',
                'Serah Terima',
            ],
        ])->assertOk();

        $penerima->refresh();
        $this->assertSame('selesai', $penerima->status);
        $this->assertNotNull($penerima->tanggal_selesai);
        $this->assertSame(100, $penerima->srProgress()['percent']);
        $this->assertSame(6, $penerima->srProgress()['completed_count']);

        // Pastikan estimasi kecepatan persentase SR berjalan aktif
        $metrics = app(ProjectMetricsService::class)->getDashboardMetrics();
        $this->assertGreaterThan(0, $metrics['kecepatan_sr_persen_per_hari']);
        $this->assertNotNull($metrics['proyeksi_tanggal_selesai']);

        // Setelah logout PIN, tamu publik TIDAK boleh mengakses foto /media/{path} maupun dashboard /
        $this->post('/petugas/logout')->assertRedirect('/petugas/login');
        $this->get('/')->assertRedirect('/petugas/login');
        $this->get($foto->url())->assertRedirect('/petugas/login');
    }

    public function test_hok_counts_unique_dates_and_historical_checkbox_respects_custom_vs_default_rates(): void
    {
        Storage::fake('local');

        $admin = User::query()->firstOrFail();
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
            'detail_kegiatan' => 'SR pertama pagi.',
            'photos' => [UploadedFile::fake()->image('p1.jpg', 640, 480)],
            'photo_stages' => ['Titik nol'],
        ])->assertOk();

        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-10',
            'petugas_ids' => [$tukang->id, $pekerja->id],
            'jenis_pekerjaan' => 'pipa',
            'panjang_pipa_meter' => 85.5,
            'detail_kegiatan' => 'Pasang pipa sore.',
            'photos' => [UploadedFile::fake()->image('pipa1.jpg', 640, 480)],
            'photo_stages' => ['Penimbunan pipa'],
        ])->assertOk();

        // 1 kegiatan di hari berikutnya (2026-11-12) -> total menjadi 2 HOK per petugas
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-12',
            'petugas_ids' => [$tukang->id, $pekerja->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $p2->id,
            'detail_kegiatan' => 'SR kedua selesai lengkap 6 tahap.',
            'photos' => [
                UploadedFile::fake()->image('a1.jpg', 640, 480),
                UploadedFile::fake()->image('a2.jpg', 640, 480),
                UploadedFile::fake()->image('a3.jpg', 640, 480),
                UploadedFile::fake()->image('a4.jpg', 640, 480),
                UploadedFile::fake()->image('a5.jpg', 640, 480),
                UploadedFile::fake()->image('a6.jpg', 640, 480),
            ],
            'photo_stages' => AbsensiKegiatan::TAHAP_SR,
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
            'target_pipa_meter' => 1000,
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

        // Pastikan estimasi gabungan SR + Pipa menghitung kecepatan kedua pekerjaan
        $dashMetrics = $metricsService->getDashboardMetrics();
        $this->assertGreaterThan(0, $dashMetrics['kecepatan_sr_persen_per_hari']);
        $this->assertGreaterThan(0, $dashMetrics['kecepatan_pipa_meter_per_hari']);
        $this->assertNotNull($dashMetrics['estimasi_sisa_hari_sr']);
        $this->assertNotNull($dashMetrics['estimasi_sisa_hari_pipa']);

        // Pastikan Rekap Petugas & Rekap HOK Admin menampilkan tabel geser horizontal, rincian kegiatan kronologis, dan tombol Download PDF (tanpa Export CSV)
        $this->get('/petugas/rekap?start_date=2026-11-01&end_date=2026-11-30')
            ->assertOk()
            ->assertSee('table-scroll-container')
            ->assertSee('sticky-col')
            ->assertSee('Rincian Kegiatan per Tanggal')
            ->assertSee('Download PDF')
            ->assertSee('Titik nol')
            ->assertSee('Penimbunan pipa');

        $this->get('/admin/rekap-hok?start_date=2026-11-01&end_date=2026-11-30')
            ->assertOk()
            ->assertSee('table-scroll-container')
            ->assertSee('sticky-col')
            ->assertSee('Rincian Kegiatan per Tanggal')
            ->assertSee('Download PDF')
            ->assertDontSee('Export CSV')
            ->assertSee('Titik nol')
            ->assertSee('Penimbunan pipa');

        // Output Rekap Absensi Admin & Petugas berupa file PDF valid (%PDF-), dukung download & preview inline
        $adminPdf = $this->get('/admin/rekap-hok/pdf?start_date=2026-11-01&end_date=2026-11-30');
        $adminPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $adminPdf->headers->get('content-type'));
        $this->assertStringContainsString('attachment;', (string) $adminPdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $adminPdf->getContent());

        $adminPdfPreview = $this->get('/admin/rekap-hok/pdf?start_date=2026-11-01&end_date=2026-11-30&mode=preview');
        $adminPdfPreview->assertOk();
        $this->assertStringContainsString('inline;', (string) $adminPdfPreview->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $adminPdfPreview->getContent());

        $petugasPdf = $this->get('/petugas/rekap/pdf?start_date=2026-11-01&end_date=2026-11-30');
        $petugasPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $petugasPdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $petugasPdf->getContent());

        // Export CSV Progres SR memakai UTF-8 BOM + delimiter ';' (Excel Indonesia) + 6 kolom tahap terpisah + total
        $csvResp = $this->get('/admin/penerima/export');
        $csvResp->assertOk();
        $csvBody = (string) $csvResp->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvBody);
        $this->assertStringContainsString('No;"No Urut PDF";"ID CPM"', $csvBody);
        $this->assertStringContainsString('"Titik Nol";"Pemasangan Klem Seadel";"Penggalian Pipa SR";"Pemasangan Rangkaian SR";Pengecoran;"Serah Terima"', $csvBody);
        $this->assertStringContainsString('TOTAL KESELURUHAN', $csvBody);

        // Proteksi CSV Formula Injection
        $this->assertSame("'=SUM(A1:A5)", CsvExportHelper::sanitizeCell('=SUM(A1:A5)'));
        $this->assertSame('-', CsvExportHelper::sanitizeCell('-'));
        $this->assertSame('120.5', CsvExportHelper::sanitizeCell('120.5'));

        // Laporan PDF resmi Matriks Progres Penerima SR (download & preview + filter status)
        $penerimaPdf = $this->get('/admin/penerima/pdf');
        $penerimaPdf->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $penerimaPdf->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF-', (string) $penerimaPdf->getContent());

        $penerimaPdfFiltered = $this->get('/admin/penerima/pdf?status=selesai&mode=preview');
        $penerimaPdfFiltered->assertOk();
        $this->assertStringContainsString('inline;', (string) $penerimaPdfFiltered->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $penerimaPdfFiltered->getContent());
    }

    public function test_reverse_geocode_returns_street_address_and_admin_can_reset_all_work(): void
    {
        Storage::fake('local');

        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                'address' => [
                    'road' => 'Jl. Poros Tanjung Makmur',
                    'village' => 'Tanjung Makmur',
                    'municipality' => 'Sinar Peninjauan',
                    'county' => 'Kabupaten Ogan Komering Ulu',
                    'state' => 'Sumatera Selatan',
                    'postcode' => '32192',
                ],
            ], 200),
        ]);

        $admin = User::query()->firstOrFail();
        $admin->update(['password' => Hash::make('AdminResetPass1!')]);
        $this->actingAs($admin);

        // Uji endpoint reverse geocoding GPS
        $geoResp = $this->getJson('/petugas/geocode/reverse?lat=-4.12345&lng=104.23456');
        $geoResp->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('road', 'Jl. Poros Tanjung Makmur');
        $this->assertStringContainsString('Jl. Poros Tanjung Makmur', (string) $geoResp->json('address'));

        // Buat 1 data pekerjaan SR lengkap 6 tahap (selesai 100%) + foto
        $petugas = Petugas::query()->firstOrFail();
        $penerima = PenerimaBantuan::query()->firstOrFail();

        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-25',
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
            'photos' => [
                UploadedFile::fake()->image('sr1.jpg', 640, 480),
                UploadedFile::fake()->image('sr2.jpg', 640, 480),
                UploadedFile::fake()->image('sr3.jpg', 640, 480),
                UploadedFile::fake()->image('sr4.jpg', 640, 480),
                UploadedFile::fake()->image('sr5.jpg', 640, 480),
                UploadedFile::fake()->image('sr6.jpg', 640, 480),
            ],
            'photo_stages' => AbsensiKegiatan::TAHAP_SR,
        ])->assertOk();

        $this->assertSame(1, AbsensiKegiatan::query()->count());
        $this->assertSame(6, FotoKegiatan::query()->count());
        $this->assertSame('selesai', $penerima->fresh()->status);

        // Reset ditolak bila konfirmasi bukan 'RESET'
        $this->post('/admin/pengaturan/reset-pekerjaan', [
            'current_password' => 'AdminResetPass1!',
            'confirm_text' => 'salah',
        ])->assertSessionHasErrors('confirm_text');
        $this->assertSame(1, AbsensiKegiatan::query()->count());

        // Reset berhasil bila password benar & ketik 'RESET'
        $this->post('/admin/pengaturan/reset-pekerjaan', [
            'current_password' => 'AdminResetPass1!',
            'confirm_text' => 'RESET',
        ])->assertRedirect('/admin/pengaturan');

        $this->assertSame(0, AbsensiKegiatan::query()->count());
        $this->assertSame(0, FotoKegiatan::query()->count());
        $this->assertSame(86, PenerimaBantuan::query()->count());
        $this->assertSame('belum', $penerima->fresh()->status);
        $this->assertNull($penerima->fresh()->tanggal_selesai);
    }

    public function test_admin_can_export_all_work_and_photos_grouped_by_beneficiary_as_zip(): void
    {
        Storage::fake('local');

        // Tamu tidak boleh mengakses endpoint ekspor ZIP Admin
        $this->get('/admin/ekspor-pekerjaan')->assertRedirect('/admin/login');

        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $petugas = Petugas::query()->aktif()->firstOrFail();
        $penerima = PenerimaBantuan::query()->orderBy('no_urut_pdf')->firstOrFail();

        // 1. Input pekerjaan SR (2 foto pada 2 tahap)
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-18',
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
            'lokasi_titik' => 'Dusun I RT 02',
            'detail_kegiatan' => 'Titik nol dan pasang klem.',
            'photos' => [
                UploadedFile::fake()->image('sr_nol.jpg', 640, 480),
                UploadedFile::fake()->image('sr_klem.jpg', 640, 480),
            ],
            'photo_stages' => [
                'Titik nol',
                'Pemasangan klem seadel',
            ],
        ])->assertOk();

        // 2. Input pekerjaan Jalur Pipa (1 foto)
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-19',
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'pipa',
            'lokasi_titik' => 'Jl. Poros Dusun II',
            'panjang_pipa_meter' => 120.5,
            'detail_kegiatan' => 'Penggalian dan penanaman pipa utama.',
            'photos' => [
                UploadedFile::fake()->image('pipa_galian.jpg', 640, 480),
            ],
            'photo_stages' => [
                'Foto sebelum di gali',
            ],
        ])->assertOk();

        // 3. Unduh ZIP lengkap
        $response = $this->get('/admin/ekspor-pekerjaan?scope=semua');
        $response->assertOk();
        $this->assertStringContainsString('application/zip', (string) $response->headers->get('content-type'));

        $zipFile = $response->baseResponse->getFile()->getPathname();
        $this->assertFileExists($zipFile);

        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipFile) === true);

        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[] = $zip->getNameIndex($i);
        }
        $pdfInZip = (string) $zip->getFromName('00_LAPORAN_PROGRES_SR.pdf');
        $hokPdfInZip = (string) $zip->getFromName('00_REKAP_ABSENSI_HOK.pdf');
        $csvInZip = (string) $zip->getFromName('01_REKAP_PENERIMA_SR.csv');
        $logCsvInZip = (string) $zip->getFromName('02_LOG_SEMUA_PEKERJAAN.csv');
        $zip->close();

        $this->assertContains('00_RINGKASAN_PROYEK.txt', $entries);
        $this->assertContains('00_LAPORAN_PROGRES_SR.pdf', $entries);
        $this->assertContains('00_REKAP_ABSENSI_HOK.pdf', $entries);
        $this->assertContains('01_REKAP_PENERIMA_SR.csv', $entries);
        $this->assertContains('02_LOG_SEMUA_PEKERJAAN.csv', $entries);
        $this->assertStringStartsWith('%PDF-', $pdfInZip);
        $this->assertStringStartsWith('%PDF-', $hokPdfInZip);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csvInZip);
        $this->assertStringContainsString(';', $csvInZip);
        $this->assertStringContainsString('"Status Sesi"', $logCsvInZip);
        $this->assertStringContainsString('"Sumber Input"', $logCsvInZip);

        // Pastikan foto SR masuk ke folder penerima masing-masing dengan nama tahap + ringkasan.txt
        $srEntries = array_values(array_filter($entries, fn (string $e) => str_starts_with($e, 'Pemasangan_SR/')));
        $this->assertNotEmpty(array_filter($srEntries, fn (string $e) => str_ends_with($e, '/ringkasan.txt')));
        $this->assertNotEmpty(array_filter($srEntries, fn (string $e) => str_contains($e, '01_Titik_nol_2026-11-18_01.jpg')));
        $this->assertNotEmpty(array_filter($srEntries, fn (string $e) => str_contains($e, '02_Pemasangan_klem_seadel_2026-11-18_02.jpg')));

        // Pastikan foto Pipa masuk ke folder Pemasangan_Jalur_Pipa/{tgl}_{lokasi}_#{id}/
        $pipaEntries = array_values(array_filter($entries, fn (string $e) => str_starts_with($e, 'Pemasangan_Jalur_Pipa/')));
        $this->assertNotEmpty(array_filter($pipaEntries, fn (string $e) => str_ends_with($e, '/ringkasan.txt')));
        $this->assertNotEmpty(array_filter($pipaEntries, fn (string $e) => str_contains($e, '01_Foto_sebelum_di_gali_01.jpg')));

        @unlink($zipFile);
    }

    public function test_pipe_excavation_hok_counts_accurately_including_backdated_and_per_jenis_mode(): void
    {
        Storage::fake('local');

        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $tukang = Petugas::query()->whereNotNull('upah_hok_khusus')->firstOrFail(); // 130.000
        $pekerja = Petugas::query()->whereNull('upah_hok_khusus')->firstOrFail();   // 100.000
        $p1 = PenerimaBantuan::query()->firstOrFail();

        // Set tanggal_mulai = 2026-11-15 (lebih baru dari pekerjaan galian pipa yang backdated ke 2026-10-25)
        $setting = ProjectSetting::current();
        $setting->update(['tanggal_mulai' => '2026-11-15']);

        // 1. Pekerjaan Galian Pipa MURNI (tanpa SR) pada tanggal sebelum tanggal_mulai (2026-10-25)
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-10-25',
            'petugas_ids' => [$tukang->id, $pekerja->id],
            'jenis_pekerjaan' => 'pipa',
            'lokasi_titik' => 'Galian Jalur Utama Dusun I',
            'panjang_pipa_meter' => 75.25,
            'detail_kegiatan' => 'Galian parit pipa utama 75.25 meter.',
            'photos' => [UploadedFile::fake()->image('galian1.jpg', 640, 480)],
            'photo_stages' => ['Foto sebelum di gali'],
        ])->assertOk();

        // 2. Pada tanggal 2026-11-20, pekerja mengikuti SR dan juga Galian Pipa
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-20',
            'petugas_ids' => [$tukang->id, $pekerja->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $p1->id,
            'photos' => [UploadedFile::fake()->image('sr_same.jpg', 640, 480)],
            'photo_stages' => ['Titik nol'],
        ])->assertOk();

        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-20',
            'petugas_ids' => [$tukang->id, $pekerja->id],
            'jenis_pekerjaan' => 'pipa',
            'lokasi_titik' => 'Galian Dusun II',
            'panjang_pipa_meter' => 40,
            'photos' => [UploadedFile::fake()->image('pipa_same.jpg', 640, 480)],
            'photo_stages' => ['Setelah galian dan pemasangan pipa'],
        ])->assertOk();

        $metricsService = app(ProjectMetricsService::class);

        // Rentang "Semua Periode" WAJIB mencakup 2026-10-25 meski tanggal_mulai = 2026-11-15!
        [$allStart, $allEnd] = $metricsService->resolveAllPeriodRange();
        $this->assertSame('2026-10-25', $allStart);

        // Mode default (per_hari): 2026-10-25 (1 HOK Pipa) + 2026-11-20 (1 HOK gabungan) = 2 HOK
        $rekapAll = $metricsService->getHokRecap($allStart, $allEnd, 'semua');
        $rowPekerja = $rekapAll['rows']->firstWhere('petugas.id', $pekerja->id);
        $this->assertSame(2, $rowPekerja['jumlah_hok']);
        $this->assertSame(1, $rowPekerja['hari_sr']);
        $this->assertSame(2, $rowPekerja['hari_pipa']);
        $this->assertSame(200000, $rowPekerja['estimasi_upah']);

        // Filter khusus Jalur Pipa (?jenis=pipa) -> harus menghitung 2 HOK galian pipa penuh!
        $rekapPipa = $metricsService->getHokRecap($allStart, $allEnd, 'pipa');
        $rowPekerjaPipa = $rekapPipa['rows']->firstWhere('petugas.id', $pekerja->id);
        $this->assertSame(2, $rowPekerjaPipa['jumlah_hok']);
        $this->assertSame(200000, $rowPekerjaPipa['estimasi_upah']);

        // Filter bulan November saja harus mendeteksi 1 kegiatan di luar rentang (2026-10-25)
        $rekapNov = $metricsService->getHokRecap('2026-11-01', '2026-11-30', 'semua');
        $this->assertSame(1, $rekapNov['outside_range_count']);

        // Ubah mode HOK ke 'per_jenis_per_hari' -> 2026-10-25 (1 Pipa) + 2026-11-20 (1 SR + 1 Pipa) = 3 HOK!
        $this->put('/admin/pengaturan', [
            'nama_proyek' => $setting->nama_proyek,
            'desa_default' => $setting->desa_default,
            'kecamatan_default' => $setting->kecamatan_default,
            'default_upah_hok' => 100000,
            'hok_mode' => ProjectSetting::HOK_MODE_PER_JENIS,
        ])->assertRedirect('/admin/pengaturan')->assertSessionHasNoErrors();

        $rekapPerJenis = $metricsService->getHokRecap($allStart, $allEnd, 'semua');
        $rowPekerjaPerJenis = $rekapPerJenis['rows']->firstWhere('petugas.id', $pekerja->id);
        $this->assertSame(3, $rowPekerjaPerJenis['jumlah_hok']);
        $this->assertSame(300000, $rowPekerjaPerJenis['estimasi_upah']);

        // Pastikan halaman Admin & Petugas dengan preset=semua & jenis=pipa + PDF berjalan lancar
        $this->get('/admin/rekap-hok?preset=semua&jenis=pipa')->assertOk()->assertSee('Galian Jalur Utama Dusun I');
        $this->get('/petugas/rekap?preset=semua&jenis=pipa')->assertOk()->assertSee('Galian Jalur Utama Dusun I');
        $pdfPipa = $this->get('/admin/rekap-hok/pdf?preset=semua&jenis=pipa');
        $pdfPipa->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $pdfPipa->getContent());
    }

    public function test_hamp_budget_calculates_hok_quota_automatically_and_stays_admin_only(): void
    {
        Storage::fake('local');

        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $setting = ProjectSetting::current();

        // 1. Input Dana Program HAMP dengan format titik ribuan (250.000.000) + porsi HOK 25% -> Pagu 62.500.000
        $this->put('/admin/pengaturan', [
            'nama_proyek' => $setting->nama_proyek,
            'desa_default' => $setting->desa_default,
            'kecamatan_default' => $setting->kecamatan_default,
            'default_upah_hok' => 100000,
            'dana_program_hamp' => '250.000.000',
            'persen_alokasi_hok' => 25,
        ])->assertRedirect('/admin/pengaturan')->assertSessionHasNoErrors();

        $metricsService = app(ProjectMetricsService::class);
        $budget = $metricsService->getHokBudgetSummary();

        $this->assertTrue($budget['is_configured']);
        $this->assertSame(250000000, $budget['dana_program_hamp']);
        $this->assertSame(62500000, $budget['pagu_dana_hok']);
        $this->assertSame(187500000, $budget['alokasi_non_hok']);
        $this->assertSame(625, $budget['kuota_hok_standar']);
        $this->assertGreaterThan(0, $budget['kuota_hok_realistis']);
        $this->assertLessThanOrEqual($budget['kuota_hok_standar'], $budget['kuota_hok_realistis']);
        $this->assertSame('aman', $budget['status_anggaran']);

        // 2. Pagu manual lebih besar dari Dana Program HAMP harus ditolak validasi
        $this->put('/admin/pengaturan', [
            'nama_proyek' => $setting->nama_proyek,
            'desa_default' => $setting->desa_default,
            'kecamatan_default' => $setting->kecamatan_default,
            'default_upah_hok' => 100000,
            'dana_program_hamp' => 100000000,
            'pagu_dana_hok_manual' => 150000000,
        ])->assertSessionHasErrors('pagu_dana_hok_manual');

        // 3. Catat 1 pekerjaan galian pipa agar realisasi > pagu manual kecil -> status 'overbudget'
        $petugasIds = Petugas::query()->aktif()->pluck('id')->all();
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-28',
            'petugas_ids' => $petugasIds,
            'jenis_pekerjaan' => 'pipa',
            'panjang_pipa_meter' => 50,
            'photos' => [UploadedFile::fake()->image('over.jpg', 640, 480)],
            'photo_stages' => ['Penimbunan pipa'],
        ])->assertOk();

        $this->put('/admin/pengaturan', [
            'nama_proyek' => $setting->nama_proyek,
            'desa_default' => $setting->desa_default,
            'kecamatan_default' => $setting->kecamatan_default,
            'default_upah_hok' => 100000,
            'dana_program_hamp' => 10000000,
            'pagu_dana_hok_manual' => 100000,
        ])->assertRedirect('/admin/pengaturan')->assertSessionHasNoErrors();

        $budgetOver = $metricsService->getHokBudgetSummary();
        $this->assertSame('overbudget', $budgetOver['status_anggaran']);
        $this->assertLessThan(0, $budgetOver['sisa_dana_hok']);

        // 4. Panel Admin menampilkan kontrol pagu HOK, sedangkan Publik & Petugas TIDAK boleh menampilkan Dana HAMP
        $this->get('/admin')->assertOk()->assertSee('Kontrol Pagu HOK (Dana Program HAMP)')->assertSee('10.000.000');
        $this->get('/admin/rekap-hok')->assertOk()->assertSee('Kontrol Pagu Dana HOK');
        $this->get('/')->assertOk()->assertDontSee('10.000.000')->assertDontSee('Dana Program HAMP');
        $this->get('/petugas/rekap')->assertOk()->assertDontSee('10.000.000')->assertDontSee('Dana Program HAMP');

        // 5. PDF LPJ Admin merender bersih dengan ringkasan Pagu Anggaran HAMP
        $adminPdf = $this->get('/admin/rekap-hok/pdf?preset=semua');
        $adminPdf->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $adminPdf->getContent());
    }

    public function test_petugas_can_resume_pipe_and_sr_sessions_mark_done_today_and_reject_future_date(): void
    {
        Storage::fake('local');

        $this->post('/petugas/login', ['pin' => '2026'])->assertRedirect('/');

        $allPetugas = Petugas::query()->aktif()->orderBy('id')->get();
        $firstPetugas = $allPetugas[0];
        $secondPetugas = $allPetugas[1];
        $today = now()->toDateString();

        // 1. Tolak tanggal masa depan & tolak petugas nonaktif
        $inactive = Petugas::query()->create([
            'nama' => 'Petugas Nonaktif Uji',
            'is_active' => false,
        ]);

        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => now()->addDays(2)->toDateString(),
            'petugas_ids' => [$firstPetugas->id],
            'jenis_pekerjaan' => 'pipa',
            'photos' => [UploadedFile::fake()->image('fut.jpg', 640, 480)],
            'photo_stages' => ['Foto sebelum di gali'],
        ])->assertUnprocessable()->assertJsonValidationErrors('tanggal');

        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $today,
            'petugas_ids' => [$inactive->id],
            'jenis_pekerjaan' => 'pipa',
            'photos' => [UploadedFile::fake()->image('inact.jpg', 640, 480)],
            'photo_stages' => ['Foto sebelum di gali'],
        ])->assertUnprocessable()->assertJsonValidationErrors('petugas_ids.0');

        // 2. Pagi hari: mulai sesi Jalur Pipa tahap 1 dengan status 'berjalan' (hanya 1 petugas dulu) + uji deduplikasi lokasi berulang
        $createResp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $today,
            'petugas_ids' => [$firstPetugas->id],
            'jenis_pekerjaan' => 'pipa',
            'lokasi_titik' => 'Segmen Dusun III, Sinar Peninjauan, Sinar Peninjauan, OKU',
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
            'photos' => [UploadedFile::fake()->image('p_step1.jpg', 640, 480)],
            'photo_stages' => ['Foto sebelum di gali'],
        ])->assertOk();

        $kegiatanId = (int) $createResp->json('id');
        $kegiatan = AbsensiKegiatan::query()->findOrFail($kegiatanId);
        $this->assertSame('Segmen Dusun III, Sinar Peninjauan, OKU', $kegiatan->lokasi_titik);
        $this->assertTrue($kegiatan->isBerjalan());
        $this->assertNull($kegiatan->selesai_at);
        $this->assertSame('Portal Petugas (PIN)', $kegiatan->recorded_by);

        // Halaman Input Absen menampilkan kartu Resume Sesi Berjalan & Pengaman HOK (Smart Default)
        $this->get('/petugas/absensi/buat')
            ->assertOk()
            ->assertSee('Lanjutkan Pekerjaan Berjalan Hari Ini')
            ->assertSee('Segmen Dusun III')
            ->assertSee('Pengaman HOK Aktif');

        // Halaman Resume dapat dibuka
        $this->get("/petugas/absensi/{$kegiatanId}/lanjutkan")
            ->assertOk()
            ->assertSee('Segmen Dusun III');

        // 3. 1 jam kemudian: Resume tambah foto tahap 2 + isi meter 80m + petugas ke-2 menyusul
        $this->postJson("/petugas/absensi/{$kegiatanId}/lanjutkan", [
            'petugas_ids' => [$firstPetugas->id, $secondPetugas->id],
            'panjang_pipa_meter' => 80,
            'catatan_tambahan' => 'Galian selesai dan pipa terpasang 80m.',
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
            'photos' => [UploadedFile::fake()->image('p_step2.jpg', 640, 480)],
            'photo_stages' => ['Setelah galian dan pemasangan pipa'],
        ])->assertOk()->assertJsonPath('status_sesi', 'berjalan');

        // 4. Siang hari: Resume tambah foto tahap 3 + koreksi meter jadi 85m + Selesai Hari Ini
        $this->postJson("/petugas/absensi/{$kegiatanId}/lanjutkan", [
            'petugas_ids' => [$firstPetugas->id, $secondPetugas->id],
            'panjang_pipa_meter' => 85,
            'catatan_tambahan' => 'Penimbunan selesai rapi.',
            'status_sesi' => AbsensiKegiatan::SESI_SELESAI,
            'photos' => [UploadedFile::fake()->image('p_step3.jpg', 640, 480)],
            'photo_stages' => ['Penimbunan pipa'],
        ])->assertOk()->assertJsonPath('status_sesi', 'selesai_hari_ini');

        // Verifikasi: TETAP 1 baris AbsensiKegiatan, 3 foto terkumpul, meter = 85m (BUKAN 165m!), 2 petugas tercatat HOK!
        $this->assertSame(1, AbsensiKegiatan::query()->count());
        $kegiatan->refresh();
        $this->assertTrue($kegiatan->isSelesaiHariIni());
        $this->assertNotNull($kegiatan->selesai_at);
        $this->assertSame(3, $kegiatan->fotoKegiatan()->count());
        $this->assertCount(3, $kegiatan->allTahap());
        $this->assertEquals(85.0, (float) $kegiatan->panjang_pipa_meter);
        $this->assertSame(2, $kegiatan->petugas()->count());

        // Buka kembali sesi hari ini & tutup kembali 1-klik
        $this->post("/petugas/absensi/{$kegiatanId}/buka-kembali")->assertRedirect("/petugas/absensi/{$kegiatanId}/lanjutkan");
        $this->assertTrue($kegiatan->fresh()->isBerjalan());

        $this->post("/petugas/absensi/{$kegiatanId}/selesai")->assertRedirect();
        $this->assertTrue($kegiatan->fresh()->isSelesaiHariIni());

        // 5. SR parsial (baru tahap 1) ditandai Selesai Hari Ini -> sesi tutup, TETAPI status penerima tetap 'progres' (bukan 100% selesai!)
        $penerima = PenerimaBantuan::query()->firstOrFail();
        $srResp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $today,
            'petugas_ids' => [$firstPetugas->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
            'photos' => [UploadedFile::fake()->image('sr_nol.jpg', 640, 480)],
            'photo_stages' => ['Titik nol'],
        ])->assertOk();

        $srId = (int) $srResp->json('id');
        $this->get("/petugas/penerima/{$penerima->id}")->assertOk()->assertSee('Lanjutkan Pekerjaan Hari Ini');

        $this->post("/petugas/absensi/{$srId}/selesai")->assertRedirect();
        $this->assertTrue(AbsensiKegiatan::query()->findOrFail($srId)->isSelesaiHariIni());
        $this->assertSame('progres', $penerima->fresh()->status);
        $this->assertSame(17, $penerima->fresh()->srProgress()['percent']);

        // Tab Pekerjaan menampilkan Ringkasan Kerja Hari Ini
        $this->get('/petugas/daftar?tab=pekerjaan&periode=hari_ini')
            ->assertOk()
            ->assertSee('Ringkasan Kerja Hari Ini')
            ->assertSee('Segmen Dusun III');
    }

    public function test_admin_delete_photo_resyncs_sr_stage_and_edit_log_updates_hok_without_deleting_photos(): void
    {
        Storage::fake('local');

        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $petugasList = Petugas::query()->aktif()->orderBy('id')->get();
        $p1 = $petugasList[0];
        $p2 = $petugasList[1];
        $penerima = PenerimaBantuan::query()->firstOrFail();

        // 1. Buat SR lengkap 6 tahap (status otomatis 'selesai' 100%)
        $resp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-26',
            'petugas_ids' => [$p1->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
            'photos' => [
                UploadedFile::fake()->image('s1.jpg', 640, 480),
                UploadedFile::fake()->image('s2.jpg', 640, 480),
                UploadedFile::fake()->image('s3.jpg', 640, 480),
                UploadedFile::fake()->image('s4.jpg', 640, 480),
                UploadedFile::fake()->image('s5.jpg', 640, 480),
                UploadedFile::fake()->image('s6.jpg', 640, 480),
            ],
            'photo_stages' => AbsensiKegiatan::TAHAP_SR,
        ])->assertOk();

        $kegiatan = AbsensiKegiatan::query()->findOrFail((int) $resp->json('id'));
        $this->assertSame('selesai', $penerima->fresh()->status);
        $this->assertSame(100, $penerima->fresh()->srProgress()['percent']);

        // 2. Admin menghapus foto tahap 'Serah Terima' -> tahap Serah Terima HARUS tercabut & status kembali 'progres' (83%)!
        $fotoSerahTerima = FotoKegiatan::query()
            ->where('absensi_kegiatan_id', $kegiatan->id)
            ->where('tahap_pekerjaan', 'Serah Terima')
            ->firstOrFail();

        $this->delete("/admin/foto/{$fotoSerahTerima->id}")->assertRedirect();

        $kegiatan->refresh();
        $penerima->refresh();
        $this->assertNotContains('Serah Terima', $kegiatan->allTahap());
        $this->assertSame('progres', $penerima->status);
        $this->assertNull($penerima->tanggal_selesai);
        $this->assertSame(83, $penerima->srProgress()['percent']);

        // 3. Admin membuka halaman Edit Log dan menambahkan petugas ke-2 + mengubah catatan & status sesi tanpa hapus foto
        $this->get("/admin/absensi/{$kegiatan->id}/edit")->assertOk()->assertSee($penerima->nama);

        $photoStagePayload = $kegiatan->fotoKegiatan()->get()->mapWithKeys(
            fn (FotoKegiatan $f) => [$f->id => $f->tahap_pekerjaan]
        )->all();

        $this->put("/admin/absensi/{$kegiatan->id}", [
            'tanggal' => '2026-11-26',
            'petugas_ids' => [$p1->id, $p2->id],
            'penerima_bantuan_id' => $penerima->id,
            'lokasi_titik' => 'Dusun IV RT 01',
            'detail_kegiatan' => 'Koreksi oleh Admin: tambahan petugas ke-2 hadir.',
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
            'photo_stages' => $photoStagePayload,
        ])->assertRedirect('/admin/absensi')->assertSessionHasNoErrors();

        $kegiatan->refresh();
        $this->assertSame(2, $kegiatan->petugas()->count());
        $this->assertSame(5, $kegiatan->fotoKegiatan()->count());
        $this->assertTrue($kegiatan->isBerjalan());

        // Pastikan HOK petugas ke-2 langsung ikut terhitung di Rekap HOK!
        $rekap = app(ProjectMetricsService::class)->getHokRecap('2026-11-26', '2026-11-26');
        $this->assertSame(1, $rekap['rows']->firstWhere('petugas.id', $p2->id)['jumlah_hok']);

        // 4. Filter pencarian & status sesi pada Moderasi Absensi Admin
        $this->get('/admin/absensi?q=' . urlencode('Dusun IV') . '&status_sesi=berjalan')
            ->assertOk()
            ->assertSee($penerima->nama);
    }

    public function test_resume_idempotency_petugas_only_update_active_photo_delete_and_gps_lokasi_guard(): void
    {
        Storage::fake('local');

        $this->post('/petugas/login', ['pin' => '2026'])->assertRedirect('/');

        $petugasList = Petugas::query()->aktif()->orderBy('id')->get();
        $p1 = $petugasList[0];
        $p2 = $petugasList[1];
        $penerima = PenerimaBantuan::query()->firstOrFail();
        $today = now()->toDateString();

        // 1. Input SR hari ini dengan lokasi_manual = 'Blok K' sementara lokasi_titik GPS = 'Blok K, Rambutan, Banyuasin'
        // -> master penerima_bantuan.lokasi_titik HARUS tetap 'Blok K' (tidak tercemar GPS luar desa!)
        $create = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $today,
            'petugas_ids' => [$p1->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
            'lokasi_manual' => 'Blok K',
            'lokasi_titik' => 'Blok K, Rambutan, Banyuasin',
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
            'photos' => [UploadedFile::fake()->image('sr_nol.jpg', 640, 480)],
            'photo_stages' => ['Titik nol'],
        ])->assertOk();

        $kegiatan = AbsensiKegiatan::query()->findOrFail((int) $create->json('id'));
        $this->assertSame('Blok K', $penerima->fresh()->lokasi_titik);

        // 2. Resume koreksi pekerja susulan TANPA unggah foto baru + lokasi_titik GPS -> harus berhasil & TIDAK menimpa lokasi_titik master penerima!
        $this->postJson("/petugas/absensi/{$kegiatan->id}/lanjutkan", [
            'resume_token' => (string) Str::uuid(),
            'petugas_ids' => [$p1->id, $p2->id],
            'lokasi_titik' => 'Blok K, Rambutan, Banyuasin',
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
        ])->assertOk();
        $this->assertSame(2, $kegiatan->petugas()->count());
        $this->assertSame('Blok K', $penerima->fresh()->lokasi_titik);

        // 3. Resume dengan resume_token SAMA dikirim 2x (simulasi retry sinyal lemah) -> foto TIDAK boleh ganda!
        $resumeToken = (string) Str::uuid();
        $resumePayload = [
            'resume_token' => $resumeToken,
            'petugas_ids' => [$p1->id, $p2->id],
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
            'photos' => [UploadedFile::fake()->image('sr_klem.jpg', 640, 480)],
            'photo_stages' => ['Pemasangan klem seadel'],
        ];
        $this->postJson("/petugas/absensi/{$kegiatan->id}/lanjutkan", $resumePayload)->assertOk();
        $this->postJson("/petugas/absensi/{$kegiatan->id}/lanjutkan", $resumePayload)->assertOk();
        $this->assertSame(2, $kegiatan->fotoKegiatan()->count());

        // 4. Petugas menghapus 1 foto salah pada sesi berjalan hari ini -> berhasil & tahap tersinkron!
        $fotoKlem = $kegiatan->fotoKegiatan()->where('tahap_pekerjaan', 'Pemasangan klem seadel')->firstOrFail();
        $this->delete("/petugas/absensi/{$kegiatan->id}/foto/{$fotoKlem->id}")->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $kegiatan->fotoKegiatan()->count());
        $this->assertNotContains('Pemasangan klem seadel', $kegiatan->fresh()->allTahap());

        // Menghapus foto TERAKHIR (sisa 1 foto) -> HARUS ditolak!
        $fotoLast = $kegiatan->fotoKegiatan()->firstOrFail();
        $this->delete("/petugas/absensi/{$kegiatan->id}/foto/{$fotoLast->id}")->assertSessionHasErrors('foto');
        $this->assertSame(1, $kegiatan->fotoKegiatan()->count());

        // 5. Sesi berjalan dari tanggal KEMARIN -> tidak boleh dihapus fotonya oleh petugas & tampilkan peringatan lintas hari
        $yesterday = now()->subDay()->toDateString();
        $oldResp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $yesterday,
            'petugas_ids' => [$p1->id],
            'jenis_pekerjaan' => 'pipa',
            'lokasi_titik' => 'Segmen Kemarin',
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
            'photos' => [
                UploadedFile::fake()->image('y1.jpg', 640, 480),
                UploadedFile::fake()->image('y2.jpg', 640, 480),
            ],
            'photo_stages' => ['Foto sebelum di gali', 'Setelah galian dan pemasangan pipa'],
        ])->assertOk();

        $oldKeg = AbsensiKegiatan::query()->findOrFail((int) $oldResp->json('id'));
        $oldFoto = $oldKeg->fotoKegiatan()->firstOrFail();
        $this->delete("/petugas/absensi/{$oldKeg->id}/foto/{$oldFoto->id}")->assertSessionHasErrors('foto');

        // Petugas tidak boleh membuka kembali sesi dari hari sebelumnya lewat endpoint reopen
        $this->post("/petugas/absensi/{$oldKeg->id}/buka-kembali")->assertSessionHasErrors('sesi');

        // Halaman Resume sesi kemarin menampilkan peringatan proteksi HOK hari ini
        $this->get("/petugas/absensi/{$oldKeg->id}/lanjutkan")
            ->assertOk()
            ->assertSee('tidak menambah HOK untuk hari ini');

        // Tab Pekerjaan menampilkan badge '2/3 Tahap Pipa' & tombol 'Mulai Sesi Hari Ini' untuk sesi kemarin
        $this->get('/petugas/daftar?tab=pekerjaan')
            ->assertOk()
            ->assertSee('2/3 Tahap Pipa')
            ->assertSee('Mulai Sesi Hari Ini');

        // 6. Admin: proteksi hapus penerima yang sudah punya laporan SR + tutup massal sesi lama saja (sesi hari ini tetap berjalan)
        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $this->delete("/admin/penerima/{$penerima->id}")
            ->assertRedirect('/admin/penerima')
            ->assertSessionHas('warning');
        $this->assertDatabaseHas('penerima_bantuan', ['id' => $penerima->id]);

        $this->post('/admin/absensi/tutup-sesi-lama')->assertRedirect()->assertSessionHas('success');
        $this->assertTrue($oldKeg->fresh()->isSelesaiHariIni());
        $this->assertTrue($kegiatan->fresh()->isBerjalan());
    }

    public function test_backdated_job_from_previous_month_immediately_shows_in_default_admin_and_petugas_recap(): void
    {
        Storage::fake('local');

        $this->post('/petugas/login', ['pin' => '2026'])->assertRedirect('/');

        $pekerja = Petugas::query()->whereNull('upah_hok_khusus')->aktif()->firstOrFail();
        $lastMonthDate = now()->subMonthNoOverflow()->startOfMonth()->addDays(10)->toDateString();

        // Petugas menginput pekerjaan yang terlewat pada bulan lalu
        $resp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $lastMonthDate,
            'petugas_ids' => [$pekerja->id],
            'jenis_pekerjaan' => 'pipa',
            'lokasi_titik' => 'Segmen Susulan Bulan Lalu',
            'panjang_pipa_meter' => 35,
            'photos' => [UploadedFile::fake()->image('backdate.jpg', 640, 480)],
            'photo_stages' => ['Foto sebelum di gali'],
        ])->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertStringContainsString('Absensi tanggal', (string) $resp->json('message'));

        // Membuka Rekap Petugas TANPA parameter tanggal harus langsung menampilkan HOK bulan lalu (default: Semua Periode)
        $this->get('/petugas/rekap')
            ->assertOk()
            ->assertSee('Semua Periode')
            ->assertSee('Segmen Susulan Bulan Lalu')
            ->assertSee('1 HOK');

        // Preset bulan_lalu menampilkan pekerjaan susulan, sedangkan preset bulan_ini memunculkan banner pengingat di luar rentang
        $this->get('/petugas/rekap?preset=bulan_lalu')
            ->assertOk()
            ->assertSee('Segmen Susulan Bulan Lalu')
            ->assertSee('1 HOK');

        $this->get('/petugas/rekap?preset=bulan_ini')
            ->assertOk()
            ->assertSee('laporan kegiatan lain')
            ->assertSee('0 HOK');

        $this->get('/petugas/rekap?preset=minggu')->assertOk();
        $this->get('/petugas/rekap?preset=semua')->assertOk()->assertSee('Segmen Susulan Bulan Lalu');

        // Rekap HOK Admin & Dashboard Admin juga langsung menampilkan akumulasi HOK susulan
        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $this->get('/admin/rekap-hok')
            ->assertOk()
            ->assertSee('Semua Periode')
            ->assertSee('Segmen Susulan Bulan Lalu')
            ->assertSee('Rp 100.000');

        $this->get('/admin/rekap-hok?preset=bulan_lalu')
            ->assertOk()
            ->assertSee('Segmen Susulan Bulan Lalu');

        $this->get('/admin/rekap-hok?preset=bulan_ini')
            ->assertOk()
            ->assertSee('laporan kegiatan lain');

        $this->get('/admin')
            ->assertOk()
            ->assertSee('Total Akumulasi Upah HOK')
            ->assertSee('Rp 100.000');
    }
}
