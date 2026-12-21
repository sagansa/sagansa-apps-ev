<?php

namespace App\Support;

use App\Models\TripPlan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Klien planner-service EV (route + energi per arah + SPKLU on-route 3-lapis).
 *
 * Tiga tingkat cache/persist (diskusi 2026-12-03):
 *   A  exact cache   : kunci dgn koordinat dibulatkan ±1,1 km, TTL pendek (Redis)
 *   B  corridor      : snap ke anchor kota -> plan koridor di-cache 7 hari +
 *                      dihitung otomatis saat pertama dipakai
 *   C  trip_plans    : tiap plan sukses dipersist ke DB -> riwayat per-user,
 *                      analitik koridor, dan failover permanen saat planner mati
 *
 * Kontrak planner: tools/routing-engine/planner-service/app.py.
 */
class TripPlanner
{
    private const CORRIDOR_TTL = 604800; // 7 hari

    /**
     * @param  array{lat: float, lon: float}  $origin
     * @param  array{lat: float, lon: float}  $destination
     * @param  array{vehicle?: string, initial_soc?: float, arrival_soc_floor?: float, charger_radius_km?: float}  $opts
     * @return array respons planner (+ `source` = exact|corridor_cache|db_fallback)
     */
    public static function quick(array $origin, array $destination, array $opts = [], ?int $userId = null): array
    {
        $cfg = config('services.trip_planner');
        if (! ($cfg['enabled'] ?? true)) {
            return ['status' => 'error', 'detail' => 'planner dinonaktifkan (TRIP_PLANNER_ENABLED=false)'];
        }

        $vehicle = (string) ($opts['vehicle'] ?? 'hyundai-ioniq5-lr');
        $batteryKwh = isset($opts['battery_kwh']) && $opts['battery_kwh'] !== null ? (float) $opts['battery_kwh'] : null;

        $corridorKey = self::corridorKey($origin, $destination, $vehicle, $batteryKwh);

        // Tingkat A — exact cache, pembulatan ±1,1 km (2 desimal).
        $exactKey = self::exactCacheKey($origin, $destination, $vehicle, $opts);

        // Rute dengan `via` unik & segar: lewati exact cache + warming koridor.
        $hasVia = ! empty($opts['via']);

        if (! $hasVia && ($hit = Cache::get($exactKey))) {
            // Cache kena: respons tidak dihitung ulang, tapi plan tetap dicatat
            // utk user ini — riwayat per-user tidak boleh kosong hanya karena
            // sesi guest / user lain lebih dulu menghitung parameter yang sama.
            self::attachToUser($hit, $origin, $destination, $vehicle, $corridorKey, $userId);

            return $hit;
        }

        $ttl = (int) ($cfg['cache_ttl'] ?? 1800);

        try {
            $request = Http::timeout((int) ($cfg['timeout'] ?? 45));
            if (! empty($cfg['api_key'])) {
                $request = $request->withHeaders(['X-API-Key' => $cfg['api_key']]);
            }

            $payload = [
                'origin' => $origin,
                'destination' => $destination,
                'vehicle' => $vehicle,
                'initial_soc' => (float) ($opts['initial_soc'] ?? 90.0),
                'arrival_soc_floor' => (float) ($opts['arrival_soc_floor'] ?? 10.0),
                'charger_radius_km' => (float) ($opts['charger_radius_km'] ?? 3.0),
            ];
            // EV custom: parameters fisika dari app diteruskan ke planner.
            if (! empty($opts['custom'])) {
                $payload['custom'] = $opts['custom'];
            }
            if (! empty($opts['battery_kwh'])) {
                $payload['battery_kwh'] = (float) $opts['battery_kwh'];
            }
            if ($hasVia) {
                $payload['via'] = $opts['via'];
            }
            $resp = $request
                ->post(rtrim($cfg['base_url'], '/').'/plan/quick', $payload)
                ->throw()
                ->json();

            if (! is_array($resp)) {
                return ['status' => 'error', 'detail' => 'respons planner tidak valid'];
            }

            if (($resp['status'] ?? '') === 'ok') {
                if (! $hasVia) {
                    Cache::put($exactKey, $resp, $ttl);
                }
                // Rute `via` unik & segar: JANGAN simpan dgn corridor_key —
                // plan ini tidak boleh disajikan sebagai plan koridor user lain
                // maupun dipakai failover DB. Riwayat user tetap dicatat.
                self::persist($resp, $origin, $destination, $vehicle,
                    $hasVia ? null : $corridorKey, false, $userId);
                // Tingkat B — panaskan plan koridor (sekali per koridor per 7 hari).
                if (! $hasVia) {
                    self::warmCorridor($corridorKey, $vehicle, $batteryKwh);
                }
            } elseif (! $hasVia) {
                // Rute tak ditemukan dsb. — cache singkat agar tidak hammering.
                Cache::put($exactKey, $resp, 300);
            }

            return $resp;
        } catch (\Throwable $e) {
            Log::warning('TripPlanner: planner tidak dapat dihubungi', ['error' => $e->getMessage()]);

            // Tingkat C — failover: plan koridor dari DB. Rute `via` tidak
            // punya koridor (plan segar), jadi tidak boleh failover.
            if (! $hasVia && $corridorKey && ($fb = self::failoverFromDb($corridorKey))) {
                return $fb;
            }

            return ['status' => 'error', 'detail' => 'planner tidak dapat dihubungi', 'fallback' => true];
        }
    }

    /**
     * Runtime "charger penuh": alternatif terdekat + plan baru via kandidat.
     * Tanpa exact cache, corridor warming, atau failover DB — data harus segar.
     */
    public static function alternative(array $payload, ?int $userId = null): array
    {
        $cfg = config('services.trip_planner');
        if (! ($cfg['enabled'] ?? true)) {
            return ['status' => 'error', 'detail' => 'planner dinonaktifkan (TRIP_PLANNER_ENABLED=false)'];
        }

        try {
            $request = Http::timeout((int) ($cfg['timeout'] ?? 120));
            if (! empty($cfg['api_key'])) {
                $request = $request->withHeaders(['X-API-Key' => $cfg['api_key']]);
            }
            $resp = $request
                ->post(rtrim($cfg['base_url'], '/').'/plan/alternative', $payload)
                ->throw()
                ->json();
            if (! is_array($resp)) {
                return ['status' => 'error', 'detail' => 'respons planner tidak valid'];
            }

            return $resp;
        } catch (\Throwable $e) {
            Log::warning('TripPlanner: alternative gagal', ['error' => $e->getMessage()]);

            return ['status' => 'error', 'detail' => 'planner tidak dapat dihubungi', 'fallback' => false];
        }
    }

    /** Riwayat plan milik seorang user (tingkat C) — terbaru dipakai paling atas. */
    public static function history(int $userId, int $limit = 20): array
    {
        return TripPlan::query()
            ->where('user_id', $userId)
            ->where('is_corridor', false)
            ->latest('updated_at')
            ->limit($limit)
            ->get(['plan_uuid', 'origin_lat', 'origin_lon', 'dest_lat', 'dest_lon',
                'vehicle', 'corridor_key', 'summary', 'created_at', 'updated_at'])
            ->toArray();
    }

    /** Versi logika planner — NAIKKAN bila keluaran planner berubah, agar
     *  cache exact lama otomatis basi tanpa perlu flush manual (Redis).
     *  2026-12-21: opsi costing Valhalla toll-max (use_highways + booth cost
     *  5 s) — plan lama (rute bisa non-tol) tidak boleh disajikan lagi. */
    public const PLANNER_VERSION = '2026-12-21-toll-max';

    /** Kunci cache tingkat A — koordinat dibulatkan ±1,1 km (2 desimal) +
     *  salt versi planner (keluaran lama tidak boleh disajikan lagi). */
    public static function exactCacheKey(array $origin, array $destination, string $vehicle, array $opts): string
    {
        return sprintf('planner:quick:%s', md5(json_encode([
            self::PLANNER_VERSION,
            round((float) $origin['lat'], 2), round((float) $origin['lon'], 2),
            round((float) $destination['lat'], 2), round((float) $destination['lon'], 2),
            $vehicle,
            $opts['initial_soc'] ?? 90.0,
            $opts['arrival_soc_floor'] ?? 10.0,
            $opts['charger_radius_km'] ?? 3.0,
            $opts['stops'] ?? 'auto',
            $opts['custom'] ?? null,
            $opts['battery_kwh'] ?? null,
            $opts['via'] ?? null,
        ])));
    }

    /** "jkt>bdo|hyundai-ioniq5-lr|batt" — null bila salah satu anchor tak ter-snap.
     *  Batt = kapasitas efektif plan (null → preset); membedakan koridor per
     *  baterai supaya cache/failover tidak menyajikan plan milik baterai lain. */
    public static function corridorKey(array $origin, array $destination, string $vehicle, ?float $batteryKwh = null): ?string
    {
        $from = self::snapAnchor($origin);
        $to = self::snapAnchor($destination);
        if (! $from || ! $to || $from === $to) {
            return null;
        }

        $batt = $batteryKwh !== null ? number_format((float) $batteryKwh, 1, '.', '') : 'preset';

        return strtolower($from).'>'.strtolower($to).'|'.$vehicle.'|'.$batt;
    }

    /** Hitung & simpan plan koridor antar dua nama anchor (tingkat B / artisan warm). */
    public static function computeCorridor(string $fromAnchor, string $toAnchor, string $vehicle, ?float $batteryKwh = null): bool
    {
        $anchors = config('trip_anchors.anchors');
        $from = $anchors[$fromAnchor] ?? null;
        $to = $anchors[$toAnchor] ?? null;
        if (! $from || ! $to) {
            return false;
        }
        $corridorKey = strtolower($fromAnchor).'>'.strtolower($toAnchor).'|'.$vehicle.'|'.($batteryKwh !== null ? number_format((float) $batteryKwh, 1, '.', '') : 'preset');

        try {
            // API key wajib sama dgn jalur quick — tanpa ini planner menolak 401
            // ("X-API-Key tidak valid") dan tingkat B tak pernah terpanas.
            $http = Http::timeout((int) (config('services.trip_planner.timeout') ?? 45));
            if (! empty(config('services.trip_planner.api_key'))) {
                $http = $http->withHeaders(['X-API-Key' => config('services.trip_planner.api_key')]);
            }

            $resp = $http
                ->post(rtrim(config('services.trip_planner.base_url'), '/').'/plan/quick', [
                    'origin' => ['lat' => $from[0], 'lon' => $from[1]],
                    'destination' => ['lat' => $to[0], 'lon' => $to[1]],
                    'vehicle' => $vehicle,
                    'battery_kwh' => $batteryKwh,
                ])
                ->throw()
                ->json();

            if (($resp['status'] ?? '') !== 'ok') {
                return false;
            }
            Cache::put('planner:corridor:'.$corridorKey, $resp, self::CORRIDOR_TTL);
            self::persist($resp, ['lat' => $from[0], 'lon' => $from[1]],
                ['lat' => $to[0], 'lon' => $to[1]], $vehicle, $corridorKey, true, null);

            return true;
        } catch (\Throwable $e) {
            Log::warning('TripPlanner: warm koridor gagal', ['corridor' => $corridorKey, 'error' => $e->getMessage()]);

            return false;
        }
    }

    // ── internal ───────────────────────────────────────────────────────────

    /**
     * Catat plan yang sudah ada (jalur cache kena) ke riwayat user:
     *   - milik user ini sendiri  -> hanya touch (updated_at = terakhir dipakai)
     *   - tanpa pemilik (guest)   -> diadopsi
     *   - milik user lain / plan koridor sistem -> dikloning dgn uuid baru,
     *     agar riwayat tiap user tetap merdeka (PK plan_uuid = 1 baris per plan).
     */
    private static function attachToUser(array &$plan, array $origin, array $destination,
        string $vehicle, ?string $corridorKey, ?int $userId): void
    {
        if ($userId === null || ($plan['status'] ?? '') !== 'ok' || empty($plan['plan_uuid'])) {
            return;
        }

        try {
            $existing = TripPlan::query()->find($plan['plan_uuid']);

            if ($existing && ! $existing->is_corridor
                && $existing->user_id !== null && (int) $existing->user_id === $userId) {
                $existing->touch();

                return;
            }

            if ($existing && ($existing->is_corridor || $existing->user_id !== null)) {
                $plan['plan_uuid'] = (string) Str::uuid();
            }

            self::persist($plan, $origin, $destination, $vehicle, $corridorKey, false, $userId);
        } catch (\Throwable $e) {
            Log::warning('TripPlanner: attach riwayat gagal', ['error' => $e->getMessage()]);
        }
    }

    private static function snapAnchor(array $pt): ?string
    {
        $anchors = config('trip_anchors.anchors');
        $maxKm = (float) config('trip_anchors.snap_radius_km', 30);
        $best = null;
        foreach ($anchors as $name => $c) {
            $lat = (float) $c[0];
            $lon = (float) $c[1];
            $d = self::havKm((float) $pt['lat'], (float) $pt['lon'], $lat, $lon);
            if ($d <= $maxKm && ($best === null || $d < $best[0])) {
                $best = [$d, $name];
            }
        }

        return $best[1] ?? null;
    }

    private static function havKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $p1 = deg2rad($lat1);
        $p2 = deg2rad($lat2);
        $dp = $p2 - $p1;
        $dl = deg2rad($lon2 - $lon1);
        $h = sin($dp / 2) ** 2 + cos($p1) * cos($p2) * sin($dl / 2) ** 2;

        return 2 * 6371 * asin(min(1.0, sqrt($h)));
    }

    private static function warmCorridor(?string $corridorKey, string $vehicle, ?float $batteryKwh = null): void
    {
        if (! $corridorKey || Cache::has('planner:corridor:'.$corridorKey)) {
            return;
        }
        [$pair, $veh] = array_pad(explode('|', $corridorKey), 2, $vehicle);
        [$from, $to] = array_pad(explode('>', strtoupper($pair)), 2, null);
        if ($from && $to) {
            self::computeCorridor($from, $to, $veh, $batteryKwh);
        }
    }

    private static function persist(array $resp, array $origin, array $destination,
        string $vehicle, ?string $corridorKey, bool $isCorridor, ?int $userId): void
    {
        $uuid = $resp['plan_uuid'] ?? null;
        if (! $uuid || ($resp['status'] ?? '') !== 'ok') {
            return;
        }
        try {
            TripPlan::updateOrCreate(['plan_uuid' => $uuid], [
                'user_id' => $userId,
                'origin_lat' => $origin['lat'], 'origin_lon' => $origin['lon'],
                'dest_lat' => $destination['lat'], 'dest_lon' => $destination['lon'],
                'corridor_key' => $corridorKey, 'is_corridor' => $isCorridor,
                'vehicle' => $vehicle,
                'planner_version' => self::PLANNER_VERSION,
                'summary' => [
                    'distance_km' => $resp['route']['distance_km'] ?? null,
                    'duration_min' => $resp['route']['duration_min'] ?? null,
                    'has_toll' => $resp['route']['has_toll'] ?? null,
                    'has_ferry' => $resp['route']['has_ferry'] ?? null,
                    'energy_kwh' => $resp['energy']['energy_kwh'] ?? null,
                    'kwh_per_100km' => $resp['energy']['kwh_per_100km'] ?? null,
                    'arrival_soc' => $resp['energy']['arrival_soc'] ?? null,
                    'needs_charge_stop' => $resp['energy']['needs_charge_stop'] ?? null,
                ],
                'response' => $resp,
            ]);
        } catch (\Throwable $e) {
            Log::warning('TripPlanner: persist plan gagal', ['error' => $e->getMessage()]);
        }
    }

    private static function failoverFromDb(string $corridorKey): ?array
    {
        // Hanya plan dgn versi logika planner yang AKTIF boleh jadi failover —
        // plan versi lama (mis. pra-toll-max, rute bisa non-tol) lebih berbahaya
        // daripada error jujur; plan tanpa stempel (legacy) ikut disingkirkan.
        $plan = TripPlan::query()
            ->where('corridor_key', $corridorKey)
            ->where('planner_version', self::PLANNER_VERSION)
            ->latest()
            ->first();

        if (! $plan) {
            return null;
        }

        return array_merge($plan->response ?? [], [
            'source' => 'db_fallback',
            'plan_uuid' => $plan->plan_uuid,
            '_note' => 'plan koridor terakhir tersimpan; rute presisi dari titik Anda mungkin sedikit berbeda',
        ]);
    }
}
