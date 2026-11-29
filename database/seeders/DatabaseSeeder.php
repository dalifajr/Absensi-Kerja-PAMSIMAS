<?php

namespace Database\Seeders;

use App\Models\PenerimaBantuan;
use App\Models\Petugas;
use App\Models\ProjectSetting;
use App\Models\User;
use App\Services\PdfPenerimaParser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Akun Admin default (HANYA dibuat jika belum ada user admin sama sekali)
        if (! User::query()->exists()) {
            User::query()->create([
                'name' => 'Dzulfikri Alifajri',
                'email' => 'dzulfikrialifajri@gmail.com',
                'password' => Hash::make('Endpoint1140!'),
            ]);
            $this->command?->info('Admin default dibuat (dzulfikrialifajri@gmail.com).');
        }

        // 2. Pengaturan Proyek default (PIN awal: 2026)
        if (! ProjectSetting::query()->exists()) {
            ProjectSetting::query()->create([
                'nama_proyek' => 'HAMP PAMSIMAS 2026 - Desa Tanjung Makmur',
                'desa_default' => 'Tanjung Makmur',
                'kecamatan_default' => 'Sinar Peninjauan',
                'target_sr' => null, // otomatis mengikuti jumlah penerima aktif
                'target_pipa_meter' => 333,
                'tanggal_mulai' => now()->toDateString(),
                'target_selesai' => now()->addMonths(3)->toDateString(),
                'default_upah_hok' => 100000,
                'petugas_pin_encrypted' => Crypt::encryptString('2026'),
                'pin_version' => 1,
                'pin_updated_at' => now(),
            ]);
            $this->command?->info('Pengaturan proyek default dibuat.');
        }

        // 3. Petugas lapangan awal (dapat diedit/ditambah oleh Admin)
        if (! Petugas::query()->exists()) {
            $petugasAwal = [
                ['nama' => 'Kepala Tukang 1', 'jabatan' => 'Kepala Tukang', 'upah_hok_khusus' => 130000],
                ['nama' => 'Tukang Pipa 1', 'jabatan' => 'Tukang', 'upah_hok_khusus' => 115000],
                ['nama' => 'Tukang SR 1', 'jabatan' => 'Tukang', 'upah_hok_khusus' => 115000],
                ['nama' => 'Pekerja Lapangan 1', 'jabatan' => 'Pekerja', 'upah_hok_khusus' => null],
                ['nama' => 'Pekerja Lapangan 2', 'jabatan' => 'Pekerja', 'upah_hok_khusus' => null],
                ['nama' => 'Pekerja Lapangan 3', 'jabatan' => 'Pekerja', 'upah_hok_khusus' => null],
            ];

            DB::transaction(function () use ($petugasAwal) {
                foreach ($petugasAwal as $p) {
                    Petugas::query()->create([
                        'nama' => $p['nama'],
                        'jabatan' => $p['jabatan'],
                        'upah_hok_khusus' => $p['upah_hok_khusus'],
                        'is_active' => true,
                    ]);
                }
            });
            $this->command?->info('6 petugas lapangan awal dibuat.');
        }

        // 4. Import 86 Penerima Bantuan layak (dari JSON bersih instan, fallback parse PDF langsung)
        if (! PenerimaBantuan::query()->exists()) {
            $rows = $this->loadEligiblePenerima();

            if (count($rows) > 0) {
                DB::transaction(function () use ($rows) {
                    foreach ($rows as $row) {
                        PenerimaBantuan::query()->create([
                            'no_urut_pdf' => $row['no_urut_pdf'] ?? null,
                            'id_cpm' => $row['id_cpm'] ?? null,
                            'nama' => $row['nama'],
                            'desa' => $row['desa'] ?? 'Tanjung Makmur',
                            'kecamatan' => $row['kecamatan'] ?? 'Sinar Peninjauan',
                            'status' => PenerimaBantuan::STATUS_BELUM,
                        ]);
                    }
                });
                $this->command?->info(count($rows) . ' penerima manfaat layak (Non-MBR dilewati) berhasil dimasukkan.');
            } else {
                $this->command?->warn('Data sumber penerima manfaat (JSON/PDF) tidak ditemukan. Silakan impor via Panel Admin.');
            }
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loadEligiblePenerima(): array
    {
        $jsonPath = database_path('seeders/data/penerima_tanjung_makmur.json');
        if (is_file($jsonPath)) {
            $decoded = json_decode((string) file_get_contents($jsonPath), true);
            if (is_array($decoded) && count($decoded) > 0) {
                return $decoded;
            }
        }

        $pdfPath = base_path('Hasil Verifikasi Tanjung Makmur Kades baru.pdf');
        if (is_file($pdfPath)) {
            $result = app(PdfPenerimaParser::class)->parseFile($pdfPath);

            return $result['eligible'];
        }

        return [];
    }
}
