<?php

namespace App\Services;

use App\Models\ProjectSetting;

class LocationNormalizerService
{
    /**
     * Daftar nama desa tetangga di Kec. Sinar Peninjauan yang poligon OSM-nya kerap meleset
     * saat GPS berada di dalam wilayah Desa Tanjung Makmur.
     *
     * @var array<int, string>
     */
    private const MISDETECTED_NEIGHBOR_VILLAGES = [
        'marga mulya',
        'margamulya',
    ];

    /**
     * Normalisasi string alamat bebas: ganti desa salah deteksi ("Marga Mulya") menjadi desa proyek
     * dan hapus duplikasi segmen alamat (termasuk variasi "Desa X" vs "X" dan "Kec. Y" vs "Y").
     */
    public function normalizeAddress(?string $raw, ?ProjectSetting $setting = null): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }

        $setting ??= ProjectSetting::current();
        $desa = trim($setting->desa_default ?: 'Tanjung Makmur');
        $kec = trim($setting->kecamatan_default ?: 'Sinar Peninjauan');

        $segments = array_map('trim', explode(',', $raw));
        $normalized = [];

        foreach ($segments as $seg) {
            if ($seg === '') {
                continue;
            }

            $seg = $this->replaceMisdetectedVillage($seg, $desa);
            $normalized[] = $seg;
        }

        return $this->dedupeSegments($normalized, $desa, $kec);
    }

    /**
     * Normalisasi hasil reverse-geocoding OpenStreetMap Nominatim agar titik di Kecamatan proyek
     * selalu menggunakan nama Desa proyek (Desa Tanjung Makmur) dan tidak meleset ke Marga Mulya.
     *
     * @param  array<string, mixed>  $rawJson
     * @return array{
     *   address: ?string,
     *   road: ?string,
     *   area: ?string,
     *   village: ?string,
     *   detected_village: ?string,
     *   district: ?string,
     *   regency: ?string,
     *   state: ?string,
     *   postcode: ?string,
     *   in_project_area: bool,
     *   village_corrected: bool
     * }
     */
    public function normalizeNominatimResult(array $rawJson, ?ProjectSetting $setting = null): array
    {
        $setting ??= ProjectSetting::current();
        $desaDefault = trim($setting->desa_default ?: 'Tanjung Makmur');
        $kecDefault = trim($setting->kecamatan_default ?: 'Sinar Peninjauan');

        $addr = is_array($rawJson['address'] ?? null) ? $rawJson['address'] : [];
        $displayName = is_string($rawJson['display_name'] ?? null) ? trim($rawJson['display_name']) : '';

        $road = $this->firstNonEmpty($addr, ['road', 'pedestrian', 'footway', 'path', 'residential']);
        $area = $this->firstNonEmpty($addr, ['hamlet', 'neighbourhood', 'quarter']);
        $detectedVillage = $this->firstNonEmpty($addr, ['village', 'suburb', 'town']);
        $district = $this->firstNonEmpty($addr, ['city_district', 'municipality', 'subdistrict']);
        $regency = $this->firstNonEmpty($addr, ['county', 'city']);
        $state = $this->firstNonEmpty($addr, ['state']);
        $postcode = $this->firstNonEmpty($addr, ['postcode']);

        $haystack = mb_strtolower(implode(' | ', array_filter([
            $detectedVillage,
            $district,
            $regency,
            $displayName,
        ])));

        $kecLower = mb_strtolower($kecDefault);
        $desaLower = mb_strtolower($desaDefault);

        $matchesKec = $kecLower !== '' && str_contains($haystack, $kecLower);
        $matchesDesa = $desaLower !== '' && str_contains($haystack, $desaLower);
        $matchesNeighborInOku = $this->containsMisdetectedVillage($detectedVillage ?? '')
            && (str_contains($haystack, 'ogan komering ulu') || $matchesKec || $district === null);

        $inProjectArea = $matchesKec || $matchesDesa || $matchesNeighborInOku;

        $village = $detectedVillage;
        $villageCorrected = false;

        if ($inProjectArea) {
            $canonicalVillage = str_starts_with(mb_strtolower($desaDefault), 'desa ')
                ? $desaDefault
                : 'Desa ' . $desaDefault;

            $detectedClean = $this->stripAdminPrefix((string) $detectedVillage);
            if ($detectedClean === '' || mb_strtolower($detectedClean) !== mb_strtolower($this->stripAdminPrefix($desaDefault))) {
                $villageCorrected = true;
            }

            $village = $canonicalVillage;
            if ($district === null && $kecDefault !== '') {
                $district = $kecDefault;
            }
        }

        // Bersihkan juga area/hamlet jika kebetulan berisi nama desa salah deteksi
        if ($area !== null && $this->containsMisdetectedVillage($area)) {
            $area = null;
        }

        $parts = array_values(array_filter([
            $road,
            $area,
            $village,
            $district,
            $regency,
            $state,
            $postcode,
        ], fn ($v) => is_string($v) && trim($v) !== ''));

        $formatted = count($parts) > 0
            ? $this->dedupeSegments($parts, $desaDefault, $kecDefault)
            : ($displayName !== '' ? $this->normalizeAddress($displayName, $setting) : null);

        return [
            'address' => $formatted ?: null,
            'road' => $road,
            'area' => $area,
            'village' => $village,
            'detected_village' => $detectedVillage,
            'district' => $district,
            'regency' => $regency,
            'state' => $state,
            'postcode' => $postcode,
            'in_project_area' => $inProjectArea,
            'village_corrected' => $villageCorrected,
        ];
    }

    /**
     * Bentuk teks alamat rapi untuk watermark foto (pasti memakai Desa proyek & tanpa duplikasi).
     */
    public function buildWatermarkAddress(?string $lokasiTitik, ?ProjectSetting $setting = null): string
    {
        $setting ??= ProjectSetting::current();
        $desa = trim($setting->desa_default ?: 'Tanjung Makmur');
        $kec = trim($setting->kecamatan_default ?: 'Sinar Peninjauan');

        $cleanLokasi = $this->normalizeAddress($lokasiTitik, $setting);
        $parts = [];
        if ($cleanLokasi !== '') {
            $parts[] = $cleanLokasi;
        }
        $parts[] = 'Desa ' . $this->stripAdminPrefix($desa);
        $parts[] = 'Kec. ' . $this->stripAdminPrefix($kec);

        return $this->dedupeSegments(
            array_map('trim', explode(',', implode(', ', $parts))),
            $desa,
            $kec
        );
    }

    public function containsMisdetectedVillage(?string $text): bool
    {
        $lower = mb_strtolower(trim((string) $text));
        if ($lower === '') {
            return false;
        }

        foreach (self::MISDETECTED_NEIGHBOR_VILLAGES as $bad) {
            if (str_contains($lower, $bad)) {
                return true;
            }
        }

        return false;
    }

    private function replaceMisdetectedVillage(string $segment, string $desaDefault): string
    {
        $cleanDesa = $this->stripAdminPrefix($desaDefault);
        $replaced = preg_replace('/\b(?:desa\s+)?marga\s*mulya\b/iu', 'Desa ' . $cleanDesa, $segment);

        return is_string($replaced) ? trim($replaced) : $segment;
    }

    /**
     * Hapus segmen duplikat secara cerdas (mis. "Tanjung Makmur" & "Desa Tanjung Makmur" dianggap sama).
     *
     * @param  array<int, string>  $segments
     */
    private function dedupeSegments(array $segments, string $desaDefault, string $kecDefault): string
    {
        $desaCore = mb_strtolower($this->stripAdminPrefix($desaDefault));
        $kecCore = mb_strtolower($this->stripAdminPrefix($kecDefault));

        $seen = [];
        $out = [];

        foreach ($segments as $seg) {
            $clean = trim($seg);
            if ($clean === '') {
                continue;
            }

            $core = mb_strtolower($this->stripAdminPrefix($clean));
            $key = $core !== '' ? $core : mb_strtolower($clean);

            // Jika sudah ada segmen inti yang sama, pertahankan versi yang lebih informatif (mis. dengan "Desa "/"Kec. ")
            if (isset($seen[$key])) {
                $existingIdx = $seen[$key];
                $existing = $out[$existingIdx];
                if (
                    ($key === $desaCore || $key === $kecCore)
                    && mb_strlen($clean) > mb_strlen($existing)
                ) {
                    $out[$existingIdx] = $clean;
                }
                continue;
            }

            $seen[$key] = count($out);
            $out[] = $clean;
        }

        return implode(', ', $out);
    }

    private function stripAdminPrefix(string $value): string
    {
        $stripped = preg_replace('/^(?:desa|kelurahan|kel\.?|kecamatan|kec\.?|kabupaten|kab\.?)\s+/iu', '', trim($value));

        return is_string($stripped) ? trim($stripped) : trim($value);
    }

    /**
     * @param  array<string, mixed>  $addr
     * @param  array<int, string>  $keys
     */
    private function firstNonEmpty(array $addr, array $keys): ?string
    {
        foreach ($keys as $key) {
            $val = $addr[$key] ?? null;
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
        }

        return null;
    }
}
