<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\TripPlanner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Trip planner EV: route + estimasi energi per arah + SPKLU sepanjang rute
 * (filter arah/koridor 3-lapis). Backend planner = planner-service di route1
 * (docs/ev-routing-engine-design.md §5). Mode "quick": asal–tujuan + kendaraan;
 * parameter SoC detail bersifat opsional.
 */
class TripPlannerController extends Controller
{
    public function quick(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'origin.lat' => ['required', 'numeric', 'between:-11,7'],
            'origin.lon' => ['required', 'numeric', 'between:94,142'],
            'destination.lat' => ['required', 'numeric', 'between:-11,7'],
            'destination.lon' => ['required', 'numeric', 'between:94,142'],
            'vehicle' => ['nullable', 'string', 'max:64'],
            'initial_soc' => ['nullable', 'numeric', 'between:1,100'],
            'arrival_soc_floor' => ['nullable', 'numeric', 'between:1,50'],
            'charger_radius_km' => ['nullable', 'numeric', 'between:0.5,25'],
            'stops' => ['nullable', 'string', 'in:auto,true,false'],
            // EV di luar daftar planner: baterai + daya DC wajib, fisika lain
            // diestimasi planner.
            'custom' => ['nullable', 'array'],
            'custom.name' => ['nullable', 'string', 'max:40'],
            'custom.battery_kwh' => ['required_with:custom', 'numeric', 'between:2,250'],
            'custom.max_dc_kw' => ['required_with:custom', 'numeric', 'between:5,350'],
            'battery_kwh' => ['nullable', 'numeric', 'between:2,250'],
        ]);

        $result = TripPlanner::quick(
            ['lat' => (float) $validated['origin']['lat'], 'lon' => (float) $validated['origin']['lon']],
            ['lat' => (float) $validated['destination']['lat'], 'lon' => (float) $validated['destination']['lon']],
            array_filter([
                'vehicle' => $validated['vehicle'] ?? null,
                'initial_soc' => $validated['initial_soc'] ?? null,
                'arrival_soc_floor' => $validated['arrival_soc_floor'] ?? null,
                'charger_radius_km' => $validated['charger_radius_km'] ?? null,
                'stops' => $validated['stops'] ?? null,
                'battery_kwh' => $validated['battery_kwh'] ?? null,
                'custom' => $validated['custom'] ?? null,
            ], fn ($v) => $v !== null),
            $request->user('sanctum')?->id
        );

        $httpStatus = (($result['status'] ?? '') === 'ok') ? 200 : 503;

        return response()->json([
            'status' => ($result['status'] ?? '') === 'ok' ? 'ok' : 'error',
            'data' => $result,
        ], $httpStatus);
    }

    /** Riwayat plan milik user yang sedang login (tingkat C). */
    public function history(Request $request): JsonResponse
    {
        $limit = min(50, max(1, (int) $request->query('limit', 20)));
        $plans = TripPlanner::history($request->user()->id, $limit);

        return response()->json(['status' => 'ok', 'data' => $plans, 'meta' => ['count' => count($plans)]]);
    }
}
