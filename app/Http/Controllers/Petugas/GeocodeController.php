<?php

namespace App\Http\Controllers\Petugas;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class GeocodeController extends Controller
{
    public function reverse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $lat = (float) $validated['lat'];
        $lng = (float) $validated['lng'];

        // Bulatkan 4 desimal (~11 meter) untuk cache 24 jam agar cepat & hemat kuota
        $cacheKey = sprintf('geocode:rev:%.4f:%.4f', $lat, $lng);

        $data = Cache::remember($cacheKey, 86400, function () use ($lat, $lng) {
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

                $addr = is_array($json['address'] ?? null) ? $json['address'] : [];
                $road = $addr['road']
                    ?? $addr['pedestrian']
                    ?? $addr['footway']
                    ?? $addr['path']
                    ?? $addr['residential']
                    ?? null;
                $area = $addr['hamlet']
                    ?? $addr['neighbourhood']
                    ?? $addr['quarter']
                    ?? null;
                $village = $addr['village']
                    ?? $addr['suburb']
                    ?? $addr['town']
                    ?? null;
                $district = $addr['city_district']
                    ?? $addr['municipality']
                    ?? $addr['subdistrict']
                    ?? null;
                $regency = $addr['county']
                    ?? $addr['city']
                    ?? null;
                $state = $addr['state'] ?? null;
                $postcode = $addr['postcode'] ?? null;

                $parts = array_values(array_unique(array_filter([
                    $road,
                    $area,
                    $village,
                    $district,
                    $regency,
                    $state,
                    $postcode,
                ], fn ($v) => is_string($v) && trim($v) !== '')));

                $formatted = count($parts) > 0
                    ? implode(', ', $parts)
                    : (is_string($json['display_name'] ?? null) ? trim($json['display_name']) : null);

                if (! $formatted) {
                    return null;
                }

                return [
                    'address' => $formatted,
                    'road' => $road,
                    'village' => $village,
                    'district' => $district,
                    'regency' => $regency,
                    'state' => $state,
                    'postcode' => $postcode,
                ];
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
            'details' => $data,
        ]);
    }
}
