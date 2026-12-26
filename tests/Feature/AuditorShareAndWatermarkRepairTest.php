<?php

namespace Tests\Feature;

use App\Models\AbsensiKegiatan;
use App\Models\AuditorShareLink;
use App\Models\FotoKegiatan;
use App\Models\PenerimaBantuan;
use App\Models\Petugas;
use App\Models\ProjectSetting;
use App\Models\User;
use App\Services\PhotoWatermarkRepairService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditorShareAndWatermarkRepairTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_auditor_share_hides_attendance_petugas_hok_and_excess_pipe_by_default_with_opt_in_and_revoke(): void
    {
        Storage::fake('local');

        // Tamu tidak boleh mengakses endpoint pembuatan link auditor
        $this->getJson('/petugas/bagikan-auditor')->assertStatus(401);
        $this->postJson('/petugas/bagikan-auditor', [])->assertStatus(401);

        // Set target pipa proyek = 500 meter
        $setting = ProjectSetting::current();
        $setting->update([
            'target_pipa_meter' => 500,
            'dana_program_hamp' => 250000000,
        ]);

        // Petugas login via PIN
        $this->post('/petugas/login', ['pin' => '2026'])->assertRedirect('/');

        $petugas = Petugas::query()->aktif()->orderBy('id')->firstOrFail();
        $penerima = PenerimaBantuan::query()->orderBy('no_urut_pdf')->firstOrFail();

        // 1. Buat 1 kegiatan SR dengan foto portrait HP (600x900)
        $srResp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-20',
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima->id,
            'lokasi_titik' => 'Dusun I Blok A',
            'detail_kegiatan' => 'Pemasangan titik nol SR.',
            'photos' => [UploadedFile::fake()->image('sr1.jpg', 600, 900)],
            'photo_stages' => ['Titik nol'],
        ])->assertOk();
        $srFoto = FotoKegiatan::query()->where('absensi_kegiatan_id', (int) $srResp->json('id'))->firstOrFail();

        // 2. Buat 3 sesi Jalur Pipa kronologis:
        //    - Sesi 1: 300 m (kumulatif 300 <= 500 -> DALAM TARGET)
        //    - Sesi 2: 250 m (kumulatif 300 -> 550, melintasi batas target -> IKUT, tampilan meter dibatasi ke target 500m)
        //    - Sesi 3: 150 m (dimulai saat kumulatif sudah 550 >= 500 -> MELEBIHI TARGET / EXCESS)
        $p1Resp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-21',
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'pipa',
            'lokasi_titik' => 'Jalur Utama Segmen 1',
            'panjang_pipa_meter' => 300,
            'detail_kegiatan' => 'Pemasangan jalur pipa segmen 1.',
            'photos' => [UploadedFile::fake()->image('pipa1.jpg', 640, 480)],
            'photo_stages' => ['Foto sebelum di gali'],
        ])->assertOk();
        $pipa1Foto = FotoKegiatan::query()->where('absensi_kegiatan_id', (int) $p1Resp->json('id'))->firstOrFail();

        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-22',
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'pipa',
            'lokasi_titik' => 'Jalur Utama Segmen 2',
            'panjang_pipa_meter' => 250,
            'detail_kegiatan' => 'Pemasangan jalur pipa segmen 2.',
            'photos' => [UploadedFile::fake()->image('pipa2.jpg', 640, 480)],
            'photo_stages' => ['Setelah galian dan pemasangan pipa'],
        ])->assertOk();

        $p3Resp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-23',
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'pipa',
            'lokasi_titik' => 'Segmen Tambahan Swadaya Kelebihan',
            'panjang_pipa_meter' => 150,
            'detail_kegiatan' => 'Tambahan jalur pipa melebihi target.',
            'photos' => [UploadedFile::fake()->image('pipa3.jpg', 640, 480)],
            'photo_stages' => ['Penimbunan pipa'],
        ])->assertOk();
        $pipa3Foto = FotoKegiatan::query()->where('absensi_kegiatan_id', (int) $p3Resp->json('id'))->firstOrFail();

        // 3. Petugas membuka info modal share -> terdeteksi 1 sesi kelebihan (200 m excess total)
        $this->getJson('/petugas/bagikan-auditor')
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('pipe_info.excess_count', 1)
            ->assertJsonPath('pipe_info.excess_meter', 200);

        // 4. Petugas membuat link auditor DEFAULT (include_excess_pipa = false)
        $shareDefaultResp = $this->postJson('/petugas/bagikan-auditor', [
            'label' => 'Audit Pendamping Tahap 1',
            'include_excess_pipa' => false,
            'expires_days' => 7,
        ])->assertCreated()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('link.include_excess_pipa', false);

        $tokenDefault = (string) $shareDefaultResp->json('link.token');

        // 5. Logout petugas -> uji sebagai AUDITOR (tanpa login apa pun!)
        $this->post('/petugas/logout')->assertRedirect('/petugas/login');

        // 5a. Halaman Menu 1 Auditor: Dashboard (default) -> 2 menu navigasi (Dashboard & Pekerjaan), header ringkas, popup download
        $this->get("/audit/{$tokenDefault}")
            ->assertOk()
            ->assertSee('Audit Pendamping Tahap 1')
            ->assertSee('auditor-bottom-nav')
            ->assertSee('Navigasi Auditor')
            ->assertSee('Dashboard')
            ->assertSee('Pekerjaan')
            ->assertSee('500,0 m')
            ->assertSee('downloadProgressModal')
            ->assertSee('data-export-download')
            ->assertDontSee($petugas->nama)
            ->assertDontSee('HOK')
            ->assertDontSee('Estimasi Dibayarkan')
            ->assertDontSee('Dana Program HAMP')
            ->assertDontSee('Input Absen')
            ->assertDontSee('/petugas/login', false)
            ->assertDontSee('/admin', false);

        // 5b. Halaman Menu 2 Auditor: Pekerjaan & Foto Dokumentasi
        $auditWork = $this->get("/audit/{$tokenDefault}?view=pekerjaan&tab=pekerjaan");
        $auditWork->assertOk()
            ->assertSee('Jalur Utama Segmen 1')
            ->assertSee('Jalur Utama Segmen 2')
            // Sesi pipa melebihi target TIDAK boleh tampil!
            ->assertDontSee('Segmen Tambahan Swadaya Kelebihan')
            // Informasi sensitif & menu aplikasi TIDAK boleh tampil!
            ->assertDontSee($petugas->nama)
            ->assertDontSee('HOK')
            ->assertDontSee('Estimasi Dibayarkan')
            ->assertDontSee('Dana Program HAMP')
            ->assertDontSee('Input Absen')
            ->assertDontSee('/petugas/login', false)
            ->assertDontSee('/admin', false);

        // Detail penerima SR khusus Auditor (navigasi 2 menu tetap tampil)
        $this->get("/audit/{$tokenDefault}/penerima/{$penerima->id}")
            ->assertOk()
            ->assertSee($penerima->nama)
            ->assertSee('Titik nol')
            ->assertSee('auditor-bottom-nav')
            ->assertDontSee($petugas->nama)
            ->assertDontSee('HOK');

        // Akses foto SR & pipa dalam target -> 200 OK
        $this->get("/audit/{$tokenDefault}/foto/{$srFoto->id}")->assertOk();
        $this->get("/audit/{$tokenDefault}/foto/{$pipa1Foto->id}")->assertOk();

        // Akses langsung foto milik sesi pipa MELEBIHI TARGET -> WAJIB 404!
        $this->get("/audit/{$tokenDefault}/foto/{$pipa3Foto->id}")->assertNotFound();

        // Download PDF Progres Lengkap (Laporan Utama A4 Landscape + Lembar Lampiran Foto A4 Portrait)
        $pdfResp = $this->get("/audit/{$tokenDefault}/pdf-progres-sr");
        $pdfResp->assertOk();
        $pdfBytes = (string) $pdfResp->getContent();
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertGreaterThan(1000, (int) $pdfResp->headers->get('content-length'));

        // Verifikasi struktur PDF gabungan: halaman awal Landscape (W > H), lembar lampiran foto Portrait (H > W)!
        $parsedPdf = (new \Smalot\PdfParser\Parser())->parseContent($pdfBytes);
        $pdfPages = $parsedPdf->getPages();
        $this->assertGreaterThanOrEqual(2, count($pdfPages));

        $hasLandscapePage = false;
        $hasPortraitAttachmentPage = false;
        $allPdfText = '';
        foreach ($pdfPages as $pg) {
            $box = $pg->getDetails()['MediaBox'] ?? [];
            $text = $pg->getText();
            $allPdfText .= "\n" . $text;
            if (count($box) === 4) {
                $pgW = (float) $box[2] - (float) $box[0];
                $pgH = (float) $box[3] - (float) $box[1];
                if ($pgW > $pgH) {
                    $hasLandscapePage = true;
                } elseif ($pgH > $pgW) {
                    $hasPortraitAttachmentPage = true;
                }
            }
        }
        $this->assertTrue($hasLandscapePage, 'Laporan utama PDF harus berorientasi Landscape.');
        $this->assertTrue($hasPortraitAttachmentPage, 'Lembar lampiran foto PDF harus berorientasi Portrait.');
        $this->assertStringContainsString('LAMPIRAN DOKUMENTASI FOTO PEKERJAAN', $allPdfText);
        $this->assertStringContainsString('Jalur Utama Segmen 1', $allPdfText);
        $this->assertStringNotContainsString('Segmen Tambahan Swadaya Kelebihan', $allPdfText);
        $this->assertStringNotContainsString($petugas->nama, $allPdfText);

        // 6. Admin membuat link auditor DENGAN opsi include_excess_pipa = true + cek tombol progress bar di halaman Admin
        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $this->get('/admin')->assertOk()->assertSee('downloadProgressModal')->assertSee('data-export-download');
        $this->get('/admin/penerima')->assertOk()->assertSee('data-export-download');
        $this->get('/admin/absensi')->assertOk()->assertSee('data-export-download');
        $this->get('/admin/rekap-hok')->assertOk()->assertSee('data-export-download');

        // PDF Progres Admin juga menyertakan Jalur Pipa & Foto Dokumentasi dengan Content-Length
        $adminPdf = $this->get('/admin/penerima/pdf');
        $adminPdf->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $adminPdf->getContent());
        $this->assertGreaterThan(1000, (int) $adminPdf->headers->get('content-length'));

        $shareIncludeResp = $this->postJson('/petugas/bagikan-auditor', [
            'label' => 'Audit Lengkap Dengan Kelebihan Pipa',
            'include_excess_pipa' => true,
            'expires_days' => 0,
        ])->assertCreated()
            ->assertJsonPath('link.include_excess_pipa', true);

        $tokenInclude = (string) $shareIncludeResp->json('link.token');

        // Logout admin, akses link ke-2 sebagai auditor -> Dashboard tampil 700,0 m & tab Pekerjaan tampil sesi kelebihan + fotonya!
        $this->post('/admin/logout')->assertRedirect('/petugas/login');
        $this->get("/audit/{$tokenInclude}")
            ->assertOk()
            ->assertSee('700,0 m')
            ->assertDontSee($petugas->nama)
            ->assertDontSee('HOK');

        $this->get("/audit/{$tokenInclude}?view=pekerjaan&tab=pekerjaan")
            ->assertOk()
            ->assertSee('Segmen Tambahan Swadaya Kelebihan')
            ->assertDontSee($petugas->nama)
            ->assertDontSee('HOK');

        $this->get("/audit/{$tokenInclude}/foto/{$pipa3Foto->id}")->assertOk();

        // 7. Pastikan access_count link pertama tetap 1 meski auditor berpindah-pindah tab view=pekerjaan
        $this->actingAs($admin);
        $linkModel = AuditorShareLink::query()->where('token', $tokenDefault)->firstOrFail();
        $this->assertSame(1, (int) $linkModel->access_count);

        // Admin menonaktifkan (revoke) link pertama -> hilang dari daftar link aktif & auditor mendapat 404
        $this->postJson("/petugas/bagikan-auditor/{$linkModel->id}/nonaktifkan")
            ->assertOk()
            ->assertJsonPath('link.is_active', false);

        $activeListTokens = collect($this->getJson('/petugas/bagikan-auditor')->assertOk()->json('links'))
            ->pluck('token')
            ->all();
        $this->assertNotContains($tokenDefault, $activeListTokens);
        $this->assertContains($tokenInclude, $activeListTokens);

        $this->post('/admin/logout')->assertRedirect('/petugas/login');
        $this->get("/audit/{$tokenDefault}")->assertNotFound()->assertSee('Tautan Laporan Tidak Tersedia');
        $this->get("/audit/{$tokenDefault}/foto/{$srFoto->id}")->assertNotFound();
    }

    public function test_gps_reverse_geocode_normalizes_marga_mulya_to_tanjung_makmur_and_flags_outside_area(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::sequence()
                ->push([
                    'address' => [
                        'road' => 'Jl. Poros Blok K',
                        'village' => 'Marga Mulya',
                        'municipality' => 'Sinar Peninjauan',
                        'county' => 'Ogan Komering Ulu',
                        'state' => 'Sumatera Selatan',
                        'postcode' => '32192',
                    ],
                ], 200)
                ->push([
                    'address' => [
                        'village' => 'Rambutan',
                        'county' => 'Banyuasin',
                        'state' => 'Sumatera Selatan',
                        'postcode' => '30257',
                    ],
                ], 200),
        ]);

        $this->post('/petugas/login', ['pin' => '2026'])->assertRedirect('/');

        // 1. GPS di Kec. Sinar Peninjauan yang salah terdeteksi "Marga Mulya" -> otomatis dikoreksi ke "Desa Tanjung Makmur"
        $resp1 = $this->getJson('/petugas/geocode/reverse?lat=-4.1211&lng=104.2311');
        $resp1->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('in_project_area', true)
            ->assertJsonPath('village_corrected', true);

        $addr1 = (string) $resp1->json('address');
        $this->assertStringContainsString('Desa Tanjung Makmur', $addr1);
        $this->assertStringContainsString('Sinar Peninjauan', $addr1);
        $this->assertStringNotContainsString('Marga Mulya', $addr1);

        // 2. GPS di luar kabupaten proyek (Rambutan, Banyuasin) -> in_project_area = false
        $resp2 = $this->getJson('/petugas/geocode/reverse?lat=-3.0378&lng=104.7794');
        $resp2->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('in_project_area', false);
    }

    public function test_watermark_repair_service_and_admin_endpoint_fix_old_marga_mulya_photos_with_backup(): void
    {
        Storage::fake('local');

        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $penerima = PenerimaBantuan::query()->firstOrFail();
        $penerima->update([
            'desa' => 'Marga Mulya',
            'lokasi_titik' => 'Blok K, Marga Mulya, Sinar Peninjauan, Marga Mulya',
        ]);

        $kegiatan = AbsensiKegiatan::query()->create([
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-28',
            'jenis_pekerjaan' => AbsensiKegiatan::JENIS_SR,
            'tahap_pekerjaan' => 'Titik nol',
            'tahapan_pekerjaan' => ['Titik nol'],
            'penerima_bantuan_id' => $penerima->id,
            'lokasi_titik' => 'Blok K, Marga Mulya, Sinar Peninjauan, Ogan Komering Ulu',
            'latitude' => -4.12345,
            'longitude' => 104.23456,
            'detail_kegiatan' => 'Titik nol rumah penerima.',
            'status_sesi' => AbsensiKegiatan::SESI_SELESAI,
        ]);

        // Buat gambar JPEG sintetis dengan panel watermark lama + garis biru #60a5fa pada y = 460
        $w = 800;
        $h = 600;
        $im = imagecreatetruecolor($w, $h);
        $sky = imagecolorallocate($im, 180, 210, 230);
        $panel = imagecolorallocate($im, 15, 23, 42);
        $blueLine = imagecolorallocate($im, 96, 165, 250);
        imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, $sky);
        imagefilledrectangle($im, 0, 460, $w - 1, $h - 1, $panel);
        imagefilledrectangle($im, 0, 460, $w - 1, 464, $blueLine);

        ob_start();
        imagejpeg($im, null, 85);
        $rawJpeg = (string) ob_get_clean();
        imagedestroy($im);

        $path = 'kegiatan/2026/11/old_marga_mulya.jpg';
        Storage::disk('local')->put($path, $rawJpeg);

        $foto = FotoKegiatan::query()->create([
            'absensi_kegiatan_id' => $kegiatan->id,
            'tahap_pekerjaan' => 'Titik nol',
            'file_path' => $path,
            'original_name' => 'old_marga_mulya.jpg',
            'ukuran_kb' => (int) ceil(strlen($rawJpeg) / 1024),
            'has_watermark' => true,
        ]);

        // 1. Cek inspeksi mendeteksi data & foto Marga Mulya
        $inspect = app(PhotoWatermarkRepairService::class)->inspect();
        $this->assertSame(1, $inspect['absensi_marga_mulya']);
        $this->assertSame(1, $inspect['penerima_marga_mulya']);
        $this->assertSame(1, $inspect['photos_affected']);

        // 2. Uji perintah Artisan --dry-run tidak merusak file atau DB
        $this->artisan('hamp:repair-watermarks', ['--dry-run' => true])->assertSuccessful();
        $this->assertStringContainsString('Marga Mulya', (string) $kegiatan->fresh()->lokasi_titik);

        // 3. Jalankan perbaikan via endpoint Admin
        $this->post('/admin/pengaturan/perbaiki-watermark', ['scope' => 'affected'])
            ->assertRedirect('/admin/pengaturan')
            ->assertSessionHas('success');

        // Pastikan DB bersih dari Marga Mulya dan sudah memakai Tanjung Makmur
        $kegiatan->refresh();
        $penerima->refresh();
        $this->assertStringNotContainsString('Marga Mulya', (string) $kegiatan->lokasi_titik);
        $this->assertStringContainsString('Tanjung Makmur', (string) $kegiatan->lokasi_titik);
        $this->assertSame('Tanjung Makmur', $penerima->desa);
        $this->assertStringNotContainsString('Marga Mulya', (string) $penerima->lokasi_titik);

        // Pastikan backup asli tercipta & file foto hasil perbaikan adalah JPEG valid
        Storage::disk('local')->assertExists('kegiatan_backup_wm/' . $path);
        $repairedBytes = Storage::disk('local')->get($path);
        $this->assertNotSame($rawJpeg, $repairedBytes);
        $repairedImg = imagecreatefromstring((string) $repairedBytes);
        $this->assertNotFalse($repairedImg);
        $this->assertSame($w, imagesx($repairedImg));
        $this->assertSame($h, imagesy($repairedImg));
        imagedestroy($repairedImg);
    }

    public function test_five_sr_points_in_one_day_group_cleanly_by_date_with_single_hok_and_date_filter(): void
    {
        Storage::fake('local');

        $this->post('/petugas/login', ['pin' => '2026'])->assertRedirect('/');
        $petugas = Petugas::query()->aktif()->orderBy('id')->firstOrFail();
        $fivePenerima = PenerimaBantuan::query()->orderBy('no_urut_pdf')->limit(5)->get();
        $workDate = '2026-11-29';

        foreach ($fivePenerima as $idx => $p) {
            $this->postJson('/petugas/absensi', [
                'idempotency_key' => (string) Str::uuid(),
                'tanggal' => $workDate,
                'petugas_ids' => [$petugas->id],
                'jenis_pekerjaan' => 'sr',
                'penerima_bantuan_id' => $p->id,
                'lokasi_titik' => 'Blok F Titik ' . ($idx + 1),
                'photos' => [UploadedFile::fake()->image("sr5_{$idx}.jpg", 640, 480)],
                'photo_stages' => ['Titik nol'],
            ])->assertOk();
        }

        // HOK pekerja untuk 5 SR di tanggal yang sama tetap 1 HOK!
        $rekap = app(\App\Services\ProjectMetricsService::class)->getHokRecap($workDate, $workDate);
        $this->assertSame(1, $rekap['rows']->firstWhere('petugas.id', $petugas->id)['jumlah_hok']);

        // Tab Pekerjaan Petugas mengelompokkan 5 SR pada tanggal yang sama + menampilkan progres SR & mendukung filter tanggal
        $this->get("/petugas/daftar?tab=pekerjaan&tanggal={$workDate}")
            ->assertOk()
            ->assertSee('5 SR')
            ->assertSee('5 Foto')
            ->assertSee('SR 1/5 (20%)')
            ->assertSee($fivePenerima[0]->nama)
            ->assertSee($fivePenerima[4]->nama);

        // Tab Foto Pekerjaan Auditor juga mengelompokkan 5 SR per tanggal & mendukung filter tanggal
        $shareResp = $this->postJson('/petugas/bagikan-auditor', [
            'label' => 'Uji 5 SR Harian',
            'include_excess_pipa' => false,
        ])->assertCreated();
        $token = (string) $shareResp->json('link.token');

        $this->post('/petugas/logout')->assertRedirect('/petugas/login');
        $this->get("/audit/{$token}?view=pekerjaan&tab=pekerjaan&tanggal={$workDate}")
            ->assertOk()
            ->assertSee('5 SR')
            ->assertSee('5 Foto')
            ->assertSee('SR 1/5 (20%)')
            ->assertSee($fivePenerima[0]->nama)
            ->assertDontSee($petugas->nama);
    }

    public function test_legacy_sr_stage_normalization_and_merged_sr_watermark_repair(): void
    {
        Storage::fake('local');

        $admin = User::query()->firstOrFail();
        $this->actingAs($admin);

        $petugas = Petugas::query()->aktif()->orderBy('id')->firstOrFail();
        $penerima = PenerimaBantuan::query()->orderBy('no_urut_pdf')->firstOrFail();

        // Simulasikan data lama sebelum migrasi (tahap lama 'Penggalian pipa SR' & 'Pemasangan rangkaian SR')
        $kegiatan = AbsensiKegiatan::query()->create([
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-29',
            'jenis_pekerjaan' => AbsensiKegiatan::JENIS_SR,
            'tahap_pekerjaan' => 'Penggalian pipa SR',
            'tahapan_pekerjaan' => ['Penggalian pipa SR', 'Pemasangan rangkaian SR'],
            'penerima_bantuan_id' => $penerima->id,
            'lokasi_titik' => 'Blok C RT 02',
            'detail_kegiatan' => 'Penggalian pipa SR, Pemasangan rangkaian SR',
            'status_sesi' => AbsensiKegiatan::SESI_SELESAI,
        ]);

        // Buat JPEG sintetis dengan panel watermark lama + garis biru #60a5fa
        $w = 800;
        $h = 600;
        $im = imagecreatetruecolor($w, $h);
        $bg = imagecolorallocate($im, 190, 200, 180);
        $panel = imagecolorallocate($im, 15, 23, 42);
        $blueLine = imagecolorallocate($im, 96, 165, 250);
        imagefilledrectangle($im, 0, 0, $w - 1, $h - 1, $bg);
        imagefilledrectangle($im, 0, 460, $w - 1, $h - 1, $panel);
        imagefilledrectangle($im, 0, 460, $w - 1, 464, $blueLine);
        ob_start();
        imagejpeg($im, null, 85);
        $rawJpeg = (string) ob_get_clean();
        imagedestroy($im);

        $path = 'kegiatan/2026/11/legacy_sr_galian.jpg';
        Storage::disk('local')->put($path, $rawJpeg);

        $foto = FotoKegiatan::query()->create([
            'absensi_kegiatan_id' => $kegiatan->id,
            'tahap_pekerjaan' => 'Penggalian pipa SR',
            'file_path' => $path,
            'original_name' => 'legacy_sr_galian.jpg',
            'ukuran_kb' => (int) ceil(strlen($rawJpeg) / 1024),
            'has_watermark' => true,
        ]);

        // Inspeksi mendeteksi foto tahap SR gabungan
        $inspect = app(PhotoWatermarkRepairService::class)->inspect();
        $this->assertSame(1, $inspect['photos_merged_sr']);

        // Jalankan command repair scope=merged-sr
        $this->artisan('hamp:repair-watermarks', ['--scope' => 'merged-sr'])
            ->assertExitCode(0);

        $kegiatan->refresh();
        $foto->refresh();
        $this->assertSame(AbsensiKegiatan::TAHAP_SR_GALIAN_PASANG, $foto->tahap_pekerjaan);
        $this->assertSame(AbsensiKegiatan::TAHAP_SR_GALIAN_PASANG, $kegiatan->tahap_pekerjaan);
        $this->assertSame([AbsensiKegiatan::TAHAP_SR_GALIAN_PASANG], $kegiatan->tahapan_pekerjaan);
        Storage::disk('local')->assertExists('kegiatan_backup_wm/' . $path);
        $this->assertNotSame($rawJpeg, Storage::disk('local')->get($path));

        // Jalankan repair kedua kali -> tetap berhasil & membaca dari backup asli tanpa merusak backup
        $backupBefore = Storage::disk('local')->get('kegiatan_backup_wm/' . $path);
        $this->artisan('hamp:repair-watermarks', ['--scope' => 'merged-sr'])
            ->assertExitCode(0);
        $this->assertSame($backupBefore, Storage::disk('local')->get('kegiatan_backup_wm/' . $path));

        // Submit form dengan nama tahap lama (mis. dari cache browser) tetap diterima dan dinormalisasi ke tahap baru
        $penerima2 = PenerimaBantuan::query()->orderBy('no_urut_pdf')->skip(1)->firstOrFail();
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => '2026-11-30',
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $penerima2->id,
            'photos' => [UploadedFile::fake()->image('legacy_submit.jpg', 640, 480)],
            'photo_stages' => ['Pemasangan rangkaian SR'],
        ])->assertOk();

        $savedFoto = FotoKegiatan::query()
            ->whereHas('kegiatan', fn ($q) => $q->where('penerima_bantuan_id', $penerima2->id))
            ->firstOrFail();
        $this->assertSame(AbsensiKegiatan::TAHAP_SR_GALIAN_PASANG, $savedFoto->tahap_pekerjaan);
    }

    public function test_auto_close_expired_sessions_at_2359_and_lazy_midnight_fallback(): void
    {
        Storage::fake('local');

        $petugas = Petugas::query()->aktif()->orderBy('id')->firstOrFail();
        $p1 = PenerimaBantuan::query()->orderBy('no_urut_pdf')->firstOrFail();
        $p2 = PenerimaBantuan::query()->orderBy('no_urut_pdf')->skip(1)->firstOrFail();
        $today = now('Asia/Jakarta')->toDateString();
        $yesterday = now('Asia/Jakarta')->subDay()->toDateString();

        // 1. Sesi kemarin yang ditinggal 'berjalan' sejak kemarin
        $sesiKemarin = AbsensiKegiatan::query()->create([
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $yesterday,
            'jenis_pekerjaan' => AbsensiKegiatan::JENIS_SR,
            'tahap_pekerjaan' => 'Titik nol',
            'tahapan_pekerjaan' => ['Titik nol'],
            'penerima_bantuan_id' => $p1->id,
            'detail_kegiatan' => 'Sesi SR kemarin belum ditutup.',
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
        ]);
        \Illuminate\Support\Facades\DB::table('absensi_kegiatan')
            ->where('id', $sesiKemarin->id)
            ->update(['updated_at' => now('Asia/Jakarta')->subDay()]);
        $p1->update(['status' => 'progres']);

        // 2. Sesi backdated kemarin yang BARU dibuat hari ini (tidak boleh langsung ditutup oleh lazy check!)
        $sesiBackdatedBaru = AbsensiKegiatan::query()->create([
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $yesterday,
            'jenis_pekerjaan' => AbsensiKegiatan::JENIS_PIPA,
            'tahap_pekerjaan' => 'Foto sebelum di gali',
            'tahapan_pekerjaan' => ['Foto sebelum di gali'],
            'panjang_pipa_meter' => 25,
            'detail_kegiatan' => 'Input susulan hari ini.',
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
        ]);

        // 3. Sesi hari ini yang masih 'berjalan'
        $sesiHariIni = AbsensiKegiatan::query()->create([
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $today,
            'jenis_pekerjaan' => AbsensiKegiatan::JENIS_SR,
            'tahap_pekerjaan' => 'Titik nol',
            'tahapan_pekerjaan' => ['Titik nol'],
            'penerima_bantuan_id' => $p2->id,
            'detail_kegiatan' => 'Sesi SR hari ini masih berjalan.',
            'status_sesi' => AbsensiKegiatan::SESI_BERJALAN,
        ]);

        // Lazy fallback hanya menutup sesi kemarin yang memang sudah ditinggalkan sebelum hari ini
        $closedLazy = AbsensiKegiatan::autoCloseExpiredSessions(false, true);
        $this->assertSame(1, $closedLazy);
        $this->assertTrue($sesiKemarin->fresh()->isSelesaiHariIni());
        $this->assertNotNull($sesiKemarin->fresh()->selesai_at);
        $this->assertSame('progres', $p1->fresh()->status); // Status penerima SR tidak berubah jadi 100% selesai
        $this->assertTrue($sesiBackdatedBaru->fresh()->isBerjalan());
        $this->assertTrue($sesiHariIni->fresh()->isBerjalan());

        // Command jadwal 23:59 (--include-today) menutup semua sesi berjalan sampai hari ini
        $this->artisan('hamp:close-expired-sessions', ['--include-today' => true])
            ->assertExitCode(0);

        $this->assertTrue($sesiBackdatedBaru->fresh()->isSelesaiHariIni());
        $this->assertTrue($sesiHariIni->fresh()->isSelesaiHariIni());
        $this->assertNotNull($sesiHariIni->fresh()->selesai_at);
    }

    public function test_express_same_day_multi_sr_workflow_and_continue_next_redirect(): void
    {
        Storage::fake('local');

        $this->post('/petugas/login', ['pin' => '2026'])->assertRedirect('/');

        $petugas = Petugas::query()->aktif()->orderBy('id')->firstOrFail();
        $p1 = PenerimaBantuan::query()->orderBy('no_urut_pdf')->firstOrFail();
        $today = now('Asia/Jakarta')->toDateString();

        // Submit SR pertama hari ini dengan continue_next = true -> redirect_url langsung ke /petugas/absensi/buat?next=1
        $resp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $today,
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $p1->id,
            'continue_next' => true,
            'photos' => [UploadedFile::fake()->image('express1.jpg', 640, 480)],
            'photo_stages' => ['Titik nol'],
        ])->assertOk();

        $this->assertStringContainsString('/petugas/absensi/buat?next=1', (string) $resp->json('redirect_url'));

        // Buka form input kedua di hari yang sama -> tampilkan Express Attendance Bar + checkbox continueNextCb
        $this->get('/petugas/absensi/buat?next=1')
            ->assertOk()
            ->assertSee('expressAttendanceBar')
            ->assertSee('Tim Hari Ini')
            ->assertSee('Ubah Tim / Tgl')
            ->assertSee('continueNextCb')
            ->assertSee($petugas->nama);

        // Estafet backdate (kemarin) & jenis Pipa tetap mempertahankan tanggal & jenis pada redirect_url
        $yesterday = now('Asia/Jakarta')->subDay()->toDateString();
        $p2 = PenerimaBantuan::query()->orderBy('no_urut_pdf')->skip(1)->firstOrFail();

        $backdateResp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $yesterday,
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $p2->id,
            'continue_next' => true,
            'photos' => [UploadedFile::fake()->image('bd1.jpg', 640, 480)],
            'photo_stages' => ['Titik nol'],
        ])->assertOk();

        $bdUrl = (string) $backdateResp->json('redirect_url');
        $this->assertStringContainsString('/petugas/absensi/buat?next=1', $bdUrl);
        $this->assertStringContainsString("tanggal={$yesterday}", $bdUrl);

        $this->get("/petugas/absensi/buat?next=1&tanggal={$yesterday}")
            ->assertOk()
            ->assertSee("value=\"{$yesterday}\"", false)
            ->assertSee('RECENT_DATE_TEAMS');

        $pipaRelayResp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $today,
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'pipa',
            'lokasi_titik' => 'Segmen Estafet 1',
            'panjang_pipa_meter' => 30,
            'continue_next' => true,
            'photos' => [UploadedFile::fake()->image('pipa_rel.jpg', 640, 480)],
            'photo_stages' => ['Foto sebelum di gali'],
        ])->assertOk();

        $pipaUrl = (string) $pipaRelayResp->json('redirect_url');
        $this->assertStringContainsString('/petugas/absensi/buat?next=1', $pipaUrl);
        $this->assertStringContainsString('jenis=pipa', $pipaUrl);

        // Melengkapi tahap 5 (Serah Terima) setelah 4 foto tahap 1-4 sebelumnya TIDAK boleh memunculkan peringatan "< 5 foto"
        $p3 = PenerimaBantuan::query()->orderBy('no_urut_pdf')->skip(2)->firstOrFail();
        $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $yesterday,
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $p3->id,
            'photos' => [
                UploadedFile::fake()->image('p3_1.jpg', 640, 480),
                UploadedFile::fake()->image('p3_2.jpg', 640, 480),
                UploadedFile::fake()->image('p3_3.jpg', 640, 480),
                UploadedFile::fake()->image('p3_4.jpg', 640, 480),
            ],
            'photo_stages' => AbsensiKegiatan::srPrereqStages(),
        ])->assertOk();

        $finalStageResp = $this->postJson('/petugas/absensi', [
            'idempotency_key' => (string) Str::uuid(),
            'tanggal' => $today,
            'petugas_ids' => [$petugas->id],
            'jenis_pekerjaan' => 'sr',
            'penerima_bantuan_id' => $p3->id,
            'photos' => [UploadedFile::fake()->image('p3_5.jpg', 640, 480)],
            'photo_stages' => ['Serah Terima'],
        ])->assertOk();

        $this->assertNull($finalStageResp->json('warning'));
        $this->assertSame('selesai', $p3->fresh()->status);

        // Form pencarian Tab Pekerjaan saat filter periode=hari_ini mempertahankan hidden input periode & tombol Reset
        $this->get('/petugas/daftar?tab=pekerjaan&periode=hari_ini')
            ->assertOk()
            ->assertSee('name="periode" value="hari_ini"', false)
            ->assertSee('>Reset<', false);
    }
}
