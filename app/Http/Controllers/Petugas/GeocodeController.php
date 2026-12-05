<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use App\Models\ProjectSetting;
use App\Services\LocationNormalizerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class GeocodeController extends Controller
{
    public function reverse(Request $request, LocationNormalizerService $normalizer): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];
        $setting = ProjectSetting::current();

        // Versi cache v2 + ikutkan desa/kecamatan proyek agar cache lama "Marga Mulya" langsung terganti
        $scopeHash = substr(md5(mb_strtolower(($setting->desa_default ?? '') . '|' . ($setting->kecamatan_default ?? ''))), 0, 8);
        $cacheKey = sprintf('geocode:rev:v2:%s:%.4f:%.4f', $scopeHash, $lat, $lng);

        $data = Cache::remember($cacheKey, 86400, function () use ($lat, $lng, $normalizer, $setting) {
            try {
                $response = Http::timeout(4)
                    ->withHeaders([
                        'User-Agent' => 'HampPamsimas2026/1.0 (PAMSIMAS Field Documentation)',
                        'Accept-Language' => 'id,en;q=0.8',
                    ])
                    ->get('https://nominatim.openstreetmap.org/reverse', [
                        'format' => 'jsonv2',
                        'lat' => $lat,
                        'lon' => $lng,
                        'addressdetails' => 1,
                        'zoom' => 18,
                    ]);

                if (! $response->successful()) {
                    return null;
                }

                $json = $response->json();
                if (! is_array($json)) {
                    return null;
                }

                $normalized = $normalizer->normalizeNominatimResult($json, $setting);
                if (! $normalized['address']) {
                    return null;
                }

                return $normalized;
            } catch (Throwable) {
                return null;
            }
        });

        if (! is_array($data)) {
            return response()->json([
                'ok' => false,
                'address' => null,
            ]);
        }

        return response()->json([
            'ok' => true,
            'address' => $data['address'],
            'road' => $data['road'],
            'in_project_area' => (bool) ($data['in_project_area'] ?? false),
            'village_corrected' => (bool) ($data['village_corrected'] ?? false),
            'details' => $data,
        ]);
    }
}
