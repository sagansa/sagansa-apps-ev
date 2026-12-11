<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Vehicle;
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
            // `via` opsional, tetapi bila dikirim wajib punya lat+lon — tanpa
            // koordinat planner tidak bisa menambah waypoint/stop wajib.
            'via' => ['nullable', 'array'],
            'via.lat' => ['required_with:via', 'numeric', 'between:-11,7'],
            'via.lon' => ['required_with:via', 'numeric', 'between:94,142'],
            'via.name' => ['nullable', 'string', 'max:120'],
        ]);

        $userId = $request->user('sanctum')?->id;

        $opts = array_filter([
            'vehicle' => $validated['vehicle'] ?? null,
            'initial_soc' => $validated['initial_soc'] ?? null,
            'arrival_soc_floor' => $validated['arrival_soc_floor'] ?? null,
            'charger_radius_km' => $validated['charger_radius_km'] ?? null,
            'stops' => $validated['stops'] ?? null,
            'battery_kwh' => $validated['battery_kwh'] ?? null,
            'custom' => $validated['custom'] ?? null,
            'via' => $validated['via'] ?? null,
        ], fn ($v) => $v !== null);

        // Kapasitas efektif trip HARUS berasal dari kendaraan user (My EV) —
        // bila request tidak override eksplisit (custom/garasi client). Tanpa
        // ini plan memakai baterai preset default (mis. Ioniq 5 LR = 74 kWh)
        // yang bukan kapasitas kendaraan user. Custom vehicle pakai input
        // baterai sendiri → tidak disentuh server-side.
        if (empty($validated['battery_kwh']) && empty($validated['custom']) && $userId) {
            $opts['battery_kwh'] = self::vehicleBatteryKwhForUser((int) $userId);
        }

        $result = TripPlanner::quick(
            ['lat' => (float) $validated['origin']['lat'], 'lon' => (float) $validated['origin']['lon']],
            ['lat' => (float) $validated['destination']['lat'], 'lon' => (float) $validated['destination']['lon']],
            $opts,
            $userId,
        );

        $httpStatus = (($result['status'] ?? '') === 'ok') ? 200 : 503;

        return response()->json([
            'status' => ($result['status'] ?? '') === 'ok' ? 'ok' : 'error',
            'data' => $result,
        ], $httpStatus);
    }

    /**
     * Runtime "charger penuh": cari alternatif terdekat (termasuk keluar tol)
     * plus plan baru via kandidat terpilih. Proxy tipis tanpa cache/failover.
     */
    public function alternative(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current.lat' => ['required', 'numeric', 'between:-11,7'],
            'current.lon' => ['required', 'numeric', 'between:94,142'],
            'current.soc' => ['nullable', 'numeric', 'between:1,100'],
            'failed.lat' => ['required', 'numeric', 'between:-11,7'],
            'failed.lon' => ['required', 'numeric', 'between:94,142'],
            'failed.name' => ['nullable', 'string', 'max:120'],
            'failed.charger_id' => ['nullable', 'string', 'max:64'],
            'destination.lat' => ['required', 'numeric', 'between:-11,7'],
            'destination.lon' => ['required', 'numeric', 'between:94,142'],
            'vehicle' => ['nullable', 'string', 'max:64'],
            'custom' => ['nullable', 'array'],
            'custom.name' => ['nullable', 'string', 'max:40'],
            'custom.battery_kwh' => ['required_with:custom', 'numeric', 'between:2,250'],
            'custom.max_dc_kw' => ['required_with:custom', 'numeric', 'between:5,350'],
            'custom.ac_kw' => ['nullable', 'numeric', 'between:0,22.5'],
            'battery_kwh' => ['nullable', 'numeric', 'between:2,250'],
            'consumption_km_per_kwh' => ['nullable', 'numeric', 'between:2.5,33'],
            'arrival_soc_floor' => ['nullable', 'numeric', 'between:1,50'],
            'search_radius_km' => ['nullable', 'numeric', 'between:5,50'],
            'include_exit_toll' => ['nullable', 'boolean'],
        ]);

        // Null eksplisit (mis. mobile mengirim semua field opsional = null)
        // TIDAK boleh diteruskan: field non-Optional planner (arrival_soc_floor,
        // search_radius_km, include_exit_toll, vehicle) menolak None. Buang di
        // sini agar planner memakai default-nya.
        $payload = array_filter($validated, fn ($v) => $v !== null);

        $result = TripPlanner::alternative(
            $payload, $request->user('sanctum')?->id);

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

    /**
     * Kapasitas baterai (kWh) dari kendaraan pertama user yang punya kapasitas
     * valid (2–250 kWh) — null bila tidak ada. Dipakai trip planner saat request
     * tidak override baterai eksplisit: sumber kebenaran = kendaraan user (My EV),
     * bukan baterai preset default (mis. Ioniq 5 LR = 74 kWh).
     */
    private static function vehicleBatteryKwhForUser(int $userId): ?float
    {
        $vehicles = Vehicle::query()->where('user_id', $userId)->get();

        foreach ($vehicles as $vehicle) {
            $cap = $vehicle->battery_capacity_kwh;
            if ($cap !== null && (float) $cap >= 2.0 && (float) $cap <= 250.0) {
                return (float) $cap;
            }
        }

        return null;
    }
}
