<?php

namespace App\Services;

use App\Models\PenerimaBantuan;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;

class PdfPenerimaParser
{
    /** @var array<string, string> */
    private static array $rawTextCache = [];

    /**
     * Parse PDF hasil verifikasi HAMP dan pisahkan baris layak (Diusulkan)
     * dari baris yang dilewati (Tidak Layak / Masyarakat Tidak masuk kategori MBR).
     *
     * @return array{
     *   eligible: array<int, array<string, mixed>>,
     *   skipped: array<int, array<string, mixed>>,
     *   total_parsed: int,
     *   duplicate_names: array<int, string>
     * }
     */
    public function parseFile(string $filePath): array
    {
        $cacheKey = (realpath($filePath) ?: $filePath) . '|' . (@filemtime($filePath) ?: 0);

        if (! isset(self::$rawTextCache[$cacheKey])) {
            $config = new Config();
            $config->setRetainImageContent(false);
            $parser = new Parser([], $config);
            $pdf = $parser->parseFile($filePath);

            $fullText = '';
            foreach ($pdf->getPages() as $page) {
                $fullText .= "\n" . $page->getText();
            }
            self::$rawTextCache[$cacheKey] = $fullText;
        }

        return $this->parseText(self::$rawTextCache[$cacheKey]);
    }

    /**
     * @return array{
     *   eligible: array<int, array<string, mixed>>,
     *   skipped: array<int, array<string, mixed>>,
     *   total_parsed: int,
     *   duplicate_names: array<int, string>
     * }
     */
    public function parseText(string $rawText): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $rawText);
        // Bersihkan header/footer yang bisa menyela antar halaman
        $text = preg_replace('/DAFTAR\s+HASIL\s+VERIFIKASI.*?KAB\.\s*OGAN\s+KOMERING\s+ULU/is', "\n", $text) ?? $text;
        $text = preg_replace('/^\s*No\.\s*ID\s*CPM.*$/im', '', $text) ?? $text;
        $text = preg_replace('/^\s*(No\.|ID CPM|Nama CPM|Desa\s*\/\s*Kelurahan|Kecamatan|Hasil Verifikasi|Keterangan|FOTO)\s*$/im', '', $text) ?? $text;

        // Tangkap setiap blok baris: No urut + ID CPM (opsional tanda petik, boleh menempel tanpa spasi ke nama) + detail + status + keterangan
        $pattern = '/(?:^|\n)\s*(\d{1,4})\s+(\'?\d{13,18})\s*(.+?)\s+(Diusulkan|Tidak\s+Layak)(.*?)(?=(?:\n\s*\d{1,4}\s+\'?\d{13,18})|\n\s*1\.\s+Muhammad|\n\s*Baturaja,|\n\s*Mengetahui|\z)/is';

        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER);

        $eligible = [];
        $skipped = [];
        $nameCounts = [];

        $existingNames = PenerimaBantuan::query()
            ->pluck('nama')
            ->map(fn ($n) => mb_strtolower(trim((string) $n)))
            ->all();
        $existingIds = PenerimaBantuan::query()
            ->whereNotNull('id_cpm')
            ->pluck('id_cpm')
            ->map(fn ($i) => trim((string) $i))
            ->all();

        foreach ($matches as $match) {
            $noUrut = (int) trim($match[1]);
            $idCpm = ltrim(trim($match[2]), "'` ");
            $middleRaw = trim($match[3]);
            $hasilVerifikasi = preg_replace('/\s+/', ' ', trim($match[4])) ?? trim($match[4]);
            $keterangan = preg_replace('/\s+/', ' ', trim($match[5])) ?? '';
            $keterangan = preg_replace('/\bFOTO\b/i', '', $keterangan) ?? $keterangan;
            $keterangan = trim($keterangan);

            [$nama, $desa, $kecamatan] = $this->splitMiddleColumns($middleRaw);

            $isNonMbr = (bool) preg_match('/tidak\s+masuk\s+kategori\s+mbr/i', $keterangan);
            $isTidakLayak = strcasecmp($hasilVerifikasi, 'Tidak Layak') === 0;

            $row = [
                'no_urut_pdf' => $noUrut,
                'id_cpm' => $idCpm,
                'nama' => $nama,
                'desa' => $desa,
                'kecamatan' => $kecamatan,
                'hasil_verifikasi' => $hasilVerifikasi,
                'keterangan' => $keterangan,
                'is_duplicate_in_file' => false,
                'already_exists_in_db' => in_array($idCpm, $existingIds, true)
                    || in_array(mb_strtolower($nama), $existingNames, true),
            ];

            if ($isNonMbr || $isTidakLayak) {
                $row['skip_reason'] = $isNonMbr
                    ? 'Masyarakat Tidak masuk kategori MBR'
                    : 'Hasil verifikasi: ' . $hasilVerifikasi;
                $skipped[] = $row;
                continue;
            }

            $key = mb_strtolower($nama);
            $nameCounts[$key] = ($nameCounts[$key] ?? 0) + 1;
            $eligible[] = $row;
        }

        $duplicateNames = [];
        foreach ($eligible as &$row) {
            $key = mb_strtolower($row['nama']);
            if (($nameCounts[$key] ?? 0) > 1) {
                $row['is_duplicate_in_file'] = true;
                if (! in_array($row['nama'], $duplicateNames, true)) {
                    $duplicateNames[] = $row['nama'];
                }
            }
        }
        unset($row);

        return [
            'eligible' => $eligible,
            'skipped' => $skipped,
            'total_parsed' => count($eligible) + count($skipped),
            'duplicate_names' => $duplicateNames,
        ];
    }

    /**
     * Pisahkan blok teks tengah menjadi [nama, desa, kecamatan].
     * Menangani format tab/spasi lebar maupun baris terpisah.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    protected function splitMiddleColumns(string $middleRaw): array
    {
        // Kasus umum PDF HAMP OKU: pola "Tanjung Makmur" + "Sinar Peninjauan" (boleh menempel ke ujung nama panjang)
        if (preg_match('/^(.*?)\s*(Tanjung\s+Makmur)\s+(Sinar\s+Peninjauan)$/is', $middleRaw, $m)) {
            return [
                $this->cleanSpace($m[1]),
                $this->cleanSpace($m[2]),
                $this->cleanSpace($m[3]),
            ];
        }

        // Fallback umum berbasis baris (untuk PDF desa/kecamatan lain)
        $lines = array_values(array_filter(
            array_map(fn ($l) => $this->cleanSpace($l), explode("\n", $middleRaw)),
            fn ($l) => $l !== ''
        ));

        if (count($lines) >= 3) {
            $kecamatan = array_pop($lines);
            $desa = array_pop($lines);
            $nama = implode(' ', $lines);

            return [$nama, $desa, $kecamatan];
        }

        // Fallback berbasis tab / multi-spasi
        $parts = array_values(array_filter(
            array_map(fn ($p) => $this->cleanSpace($p), preg_split('/\t|\s{2,}/', $middleRaw) ?: []),
            fn ($p) => $p !== ''
        ));

        if (count($parts) >= 3) {
            $kecamatan = array_pop($parts);
            $desa = array_pop($parts);
            $nama = implode(' ', $parts);

            return [$nama, $desa, $kecamatan];
        }

        return [
            $this->cleanSpace($middleRaw),
            'Tanjung Makmur',
            'Sinar Peninjauan',
        ];
    }

    protected function cleanSpace(string $value): string
    {
        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }
}
