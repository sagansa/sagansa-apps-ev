<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\ChargerLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Lokasi "Rumah" satu tap.
 *
 * Lokasi tetap wajib (atribusi SPKLU bergantung padanya), tetapi memaksa user
 * membuat lokasi baru setiap kali adalah gesekan tambahan. Endpoint ini
 * get-or-create dan idempoten: panggilan kedua mengembalikan baris yang sama.
 *
 * Koordinat opsional — bila kosong dipakai 0,0 dan user dapat memperbaikinya
 * lewat layar lokasi. `location_on = 2` adalah penanda home yang dipakai
 * perhitungan biaya (PlnTariffService::computeHomeCost).
 */
class HomeLocationController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'provider_id' => 'nullable|integer',
        ]);

        $existing = ChargerLocation::where('user_id', Auth::id())
            ->where('location_on', 2)
            ->orderBy('id')
            ->first();

        if ($existing !== null) {
            return response()->json([
                'success' => true,
                'data' => $this->payload($existing),
            ]);
        }

        $location = ChargerLocation::create([
            'name' => 'Rumah',
            'latitude' => $validated['latitude'] ?? 0,
            'longitude' => $validated['longitude'] ?? 0,
            'provider_id' => $validated['provider_id'] ?? null,
            'location_on' => 2,
            'status' => 1,
            'user_id' => Auth::id(),
            'data_source' => 'user_custom',
            'verification_status' => 'user_custom',
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->payload($location),
        ]);
    }

    private function payload(ChargerLocation $location): array
    {
        return [
            'id' => $location->id,
            'name' => $location->name,
            'location_on' => (int) $location->location_on,
            'latitude' => $location->latitude,
            'longitude' => $location->longitude,
        ];
    }
}
