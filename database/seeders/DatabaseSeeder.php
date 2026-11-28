<?php

namespace Database\Seeders;

use App\Models\PenerimaBantuan;
use App\Models\Petugas;
use App\Models\ProjectSetting;
use App\Models\User;
use App\Services\PdfPenerimaParser;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Akun Admin default
        User::query()->updateOrCreate(
            ['email' => 'admin@pamsimas.local'],
            [
                'name' => 'Admin HAMP PAMSIMAS',
                'password' => Hash::make('AdminHamp2026!'),
            ]
        );

        // 2. Pengaturan Proyek default (PIN awal: 2026)
        if (! ProjectSetting::query()->exists()) {
            ProjectSetting::query()->create([
                'nama_proyek' => 'HAMP PAMSIMAS 2026 - Desa Tanjung Makmur',
                'desa_default' => 'Tanjung Makmur',
                'kecamatan_default' => 'Sinar Peninjauan',
                'target_sr' => null, // otomatis mengikuti jumlah penerima aktif
                'target_pipa_meter' => 1000,
                'tanggal_mulai' => now()->toDateString(),
                'target_selesai' => now()->addMonths(3)->toDateString(),
                'default_upah_hok' => 100000,
                'petugas_pin_encrypted' => Crypt::encryptString('2026'),
                'pin_version' => 1,
                'pin_updated_at' => now(),
            ]);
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

            foreach ($petugasAwal as $p) {
                Petugas::query()->create([
                    'nama' => $p['nama'],
                    'jabatan' => $p['jabatan'],
                    'upah_hok_khusus' => $p['upah_hok_khusus'],
                    'is_active' => true,
                ]);
            }
        }

        // 4. Import Penerima Bantuan otomatis dari PDF verifikasi (lewati Non-MBR)
        $pdfPath = base_path('Hasil Verifikasi Tanjung Makmur Kades baru.pdf');
        if (! PenerimaBantuan::query()->exists() && file_exists($pdfPath)) {
            $result = app(PdfPenerimaParser::class)->parseFile($pdfPath);

            foreach ($result['eligible'] as $row) {
                PenerimaBantuan::query()->create([
                    'no_urut_pdf' => $row['no_urut_pdf'],
                    'id_cpm' => $row['id_cpm'],
                    'nama' => $row['nama'],
                    'desa' => $row['desa'],
                    'kecamatan' => $row['kecamatan'],
                    'status' => PenerimaBantuan::STATUS_BELUM,
                ]);
            }
        }
    }
}
