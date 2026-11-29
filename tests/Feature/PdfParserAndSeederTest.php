<?php

namespace Tests\Feature;

use App\Models\PenerimaBantuan;
use App\Models\ProjectSetting;
use App\Services\PdfPenerimaParser;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PdfParserAndSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_parser_extracts_all_86_eligible_and_skips_14_non_mbr_rows(): void
    {
        $pdfPath = base_path('Hasil Verifikasi Tanjung Makmur Kades baru.pdf');
        $this->assertFileExists($pdfPath);

        $result = app(PdfPenerimaParser::class)->parseFile($pdfPath);

        $this->assertSame(100, $result['total_parsed'], 'Harus terbaca tepat 100 baris dari PDF.');
        $this->assertCount(86, $result['eligible'], 'Harus ada 86 penerima Diusulkan.');
        $this->assertCount(14, $result['skipped'], 'Harus ada 14 baris Non-MBR yang dilewati.');

        // Pastikan nama multi-baris No. 5 terbaca utuh
        $no5 = collect($result['eligible'])->firstWhere('no_urut_pdf', 5);
        $this->assertNotNull($no5);
        $this->assertSame('Ahmad Abdul Qodir Jaelani', $no5['nama']);

        // Pastikan nama panjang yang menempel ke kolom sebelah (No. 7, 52, 87) terbaca bersih
        $no7 = collect($result['eligible'])->firstWhere('no_urut_pdf', 7);
        $this->assertNotNull($no7);
        $this->assertSame('Amin Maulana Setiawan', $no7['nama']);
        $this->assertSame('Tanjung Makmur', $no7['desa']);

        $no87 = collect($result['eligible'])->firstWhere('no_urut_pdf', 87);
        $this->assertNotNull($no87);
        $this->assertSame('Wahyu Selamet Sutrisno', $no87['nama']);

        // Pastikan tanda petik di depan ID CPM No. 17 bersih
        $no17 = collect($result['eligible'])->firstWhere('no_urut_pdf', 17);
        $this->assertNotNull($no17);
        $this->assertSame('1601291102660001', $no17['id_cpm']);

        // Pastikan duplikat Supari (No. 70 & 95) terdeteksi
        $this->assertContains('Supari', $result['duplicate_names']);

        // Pastikan Ahmat Hozali (No. 4, Non-MBR) tidak ada di eligible
        $this->assertNull(collect($result['eligible'])->firstWhere('no_urut_pdf', 4));
    }

    public function test_database_seeder_populates_admin_settings_petugas_and_eligible_penerima(): void
    {
        $this->seed(DatabaseSeeder::class);

        $seededAdmin = \App\Models\User::query()->first();
        $this->assertNotNull($seededAdmin);
        $this->assertSame(1, \App\Models\User::query()->count());
        $this->assertSame(86, PenerimaBantuan::query()->count());
        $this->assertTrue(ProjectSetting::current()->verifyPin('2026'));
        $this->assertFalse(ProjectSetting::current()->verifyPin('0000'));

        // Pastikan db:seed idempoten & tidak membuat ulang admin default jika admin kustom sudah ada
        $seededAdmin->update(['email' => 'custom@pamsimas.id']);
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(1, \App\Models\User::query()->count());
        $this->assertDatabaseHas('users', ['email' => 'custom@pamsimas.id']);
        $this->assertSame(86, PenerimaBantuan::query()->count());
    }
}
