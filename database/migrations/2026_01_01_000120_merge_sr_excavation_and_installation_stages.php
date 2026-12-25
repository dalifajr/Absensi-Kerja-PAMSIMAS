<?php

use App\Models\AbsensiKegiatan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $legacyNames = array_keys(AbsensiKegiatan::LEGACY_TAHAP_SR_MAP);
        $mergedName = AbsensiKegiatan::TAHAP_SR_GALIAN_PASANG;
        $validOrder = AbsensiKegiatan::TAHAP_SR;

        // 1. Perbarui label tahap pada seluruh foto lama yang masih memakai tahap lama
        DB::table('foto_kegiatan')
            ->whereIn('tahap_pekerjaan', $legacyNames)
            ->update(['tahap_pekerjaan' => $mergedName]);

        // 2. Perbarui tahap_pekerjaan, array JSON tahapan_pekerjaan, dan detail_kegiatan default pada absensi_kegiatan SR
        $srRows = DB::table('absensi_kegiatan')
            ->where('jenis_pekerjaan', AbsensiKegiatan::JENIS_SR)
            ->get(['id', 'tahap_pekerjaan', 'tahapan_pekerjaan', 'detail_kegiatan']);

        foreach ($srRows as $row) {
            $changed = false;

            $newMain = $row->tahap_pekerjaan;
            if (is_string($newMain) && in_array($newMain, $legacyNames, true)) {
                $newMain = $mergedName;
                $changed = true;
            }

            $decoded = is_string($row->tahapan_pekerjaan)
                ? json_decode($row->tahapan_pekerjaan, true)
                : null;
            $newTahapanJson = $row->tahapan_pekerjaan;

            if (is_array($decoded)) {
                $mapped = [];
                foreach ($decoded as $st) {
                    if (! is_string($st)) {
                        continue;
                    }
                    if (in_array($st, $legacyNames, true)) {
                        $mapped[] = $mergedName;
                        $changed = true;
                    } else {
                        $mapped[] = $st;
                    }
                }
                $unique = array_values(array_unique($mapped));
                $ordered = array_values(array_filter($validOrder, fn (string $s) => in_array($s, $unique, true)));
                foreach ($unique as $extra) {
                    if (! in_array($extra, $ordered, true)) {
                        $ordered[] = $extra;
                    }
                }
                if ($ordered !== $decoded) {
                    $newTahapanJson = json_encode($ordered, JSON_UNESCAPED_UNICODE);
                    $changed = true;
                }
                if (! $newMain && isset($ordered[0])) {
                    $newMain = $ordered[0];
                    $changed = true;
                }
            }

            $newDetail = $row->detail_kegiatan;
            if (is_string($newDetail) && $newDetail !== '') {
                $replacedDetail = str_ireplace(
                    ['Penggalian pipa SR, Pemasangan rangkaian SR', 'Pemasangan rangkaian SR, Penggalian pipa SR', 'Penggalian pipa SR', 'Pemasangan rangkaian SR'],
                    [$mergedName, $mergedName, $mergedName, $mergedName],
                    $newDetail
                );
                if ($replacedDetail !== $newDetail) {
                    $newDetail = $replacedDetail;
                    $changed = true;
                }
            }

            if ($changed) {
                DB::table('absensi_kegiatan')
                    ->where('id', $row->id)
                    ->update([
                        'tahap_pekerjaan' => $newMain,
                        'tahapan_pekerjaan' => $newTahapanJson,
                        'detail_kegiatan' => $newDetail,
                    ]);
            }
        }
    }

    public function down(): void
    {
        // Tidak memisahkan kembali data historis yang sudah digabung agar tidak kehilangan histori foto.
    }
};
