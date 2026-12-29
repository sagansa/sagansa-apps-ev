<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\SpkluLocationResource;
use App\Models\ChargingStation;
use App\Support\SpkluServing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Serving SPKLU dari lapisan KANONIK (charging_stations + charging_station_chargers).
 *
 * Contract mobile dipertahankan: GET /api/v1/spklu → {status, data:[…], links,
 * meta}; id publik = charging_stations.id. Source bisa berganti (ESDM → lainnya)
 * tanpa mengubah kontrak ini — cukup rehydrate tabel kanonik.
 */
class SpkluLocationController extends Controller
{
    /** Prefix key response cache — bump saat bentuk payload berubah. */
    private const CACHE_PREFIX = 'spklu.serving.v1.';

    public function index(Request $request)
    {
        // Jalur sinkron tanpa filter (per_page besar, halaman per halaman)
        // = titik terberat hosting — response cache 10 menit (REVISI
        // 2026-12-29, pattern PublicSpkluStatsService). Request user-spesifik
        // (search/nearby/updated_since) TIDAK di-cache: fingerprint-nya
        // unik per user sehingga hit rate-nya nol dan cache bisa bengkak.
        if ($cacheKey = $this->servingCacheKey($request)) {
            try {
                $cached = Cache::store((string) config('spklu_serving.cache_store'))
                    ->remember(
                        $cacheKey,
                        now()->addMinutes((int) config('spklu_serving.cache_ttl_minutes', 10)),
                        fn () => $this->buildIndexResponse($request)->getData(true),
                    );

                return response()->json($cached);
            } catch (\Throwable $e) {
                // Cache gagal (disk penuh dsb.) → layani langsung, jangan 500.
                Log::warning('spklu-serving: cache gagal, hitung langsung', ['error' => $e->getMessage()]);
            }
        }

        return $this->buildIndexResponse($request);
    }

    /**
     * Key cache utk request sinkron murni (tanpa search/nearby/updated_since),
     * memasukkan query string + header X-Coord-Codec (koordinat ter-encode
     * vs mentah mengubah payload). Null = request tidak layak cache.
     */
    private function servingCacheKey(Request $request): ?string
    {
        foreach (['search', 'lat', 'lng', 'radius', 'updated_since'] as $param) {
            if ($request->filled($param)) {
                return null;
            }
        }

        $query = $request->query();
        ksort($query);

        return self::CACHE_PREFIX.md5(serialize($query).'|'.(string) $request->header('X-Coord-Codec'));
    }

    private function buildIndexResponse(Request $request): \Illuminate\Http\JsonResponse
    {
        $query = SpkluServing::baseQuery();

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nama_lokasi', 'like', "%{$search}%")
                    ->orWhere('alamat', 'like', "%{$search}%");
            });
        }

        if ($request->filled('provinsi')) {
            $query->where('provinsi', trim($request->provinsi));
        }

        if ($request->filled('type_charge')) {
            $types = $this->expandTypeChargeFilter($request->type_charge);
            // Satu stasiun bisa punya beberapa kelas kecepatan sekaligus
            // (HVT: station "Ultra Fast" + box AC 22 kW/7.4 kW). Kolom
            // stations.type_charge hanya tier PRIMER (tertinggi), jadi
            // filter juga mencocokkan tier tiap charger box — sama seperti
            // filter lokal di aplikasi mobile (SpkluFilterConfig).
            $query->where(function ($q) use ($types) {
                $q->whereIn('type_charge', $types)
                  ->orWhereHas('chargerBoxes', function ($box) use ($types) {
                      $box->whereIn('type_charge', $types);
                  });
            });
        }

        if ($request->filled('watt')) {
            $query->where('watt', $request->watt);
        }

        if ($request->filled('toll_category') || $request->filled('kategori_tol')) {
            $val = trim((string) ($request->toll_category ?? $request->kategori_tol));
            $query->where(function ($q) use ($val) {
                $q->where('toll_category', $val)
                  ->orWhere('kategori_tol', $val);
            });
        }

        if ($request->filled('location_category') || $request->filled('kategori_lokasi')) {
            $val = trim((string) ($request->location_category ?? $request->kategori_lokasi));
            $query->where(function ($q) use ($val) {
                $q->where('location_category', $val)
                  ->orWhere('kategori_lokasi', $val);
            });
        }

        // Marker WAJIB dihitung SEBELUM query baris dieksekusi (paginate):
        // perubahan yang terjadi setelah snapshot ini tertangkap sinkron
        // berikutnya (lihat D5 di spec).
        $markers = SpkluServing::computeSyncMarkers();

        $updatedSince = null;
        if ($request->filled('updated_since')) {
            try {
                $updatedSince = \Illuminate\Support\Carbon::rawParse(
                    $request->string('updated_since')->toString(),
                    'UTC'
                );
            } catch (\Throwable) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'updated_since harus ISO-8601 UTC yang valid',
                ], 422);
            }
            $query->where(function ($q) use ($updatedSince) {
                $q->where('created_at', '>', $updatedSince)
                    ->orWhere('updated_at', '>', $updatedSince);
            });
        }

        $lat = $request->filled('lat') ? (float) $request->lat : null;
        $lng = $request->filled('lng') ? (float) $request->lng : null;
        $radius = $request->filled('radius') ? (float) $request->radius : null;

        if ($lat !== null && $lng !== null && $radius !== null) {
            $haversine = "(6371 * acos(cos(radians($lat)) * cos(radians(latitude)) * cos(radians(longitude) - radians($lng)) + sin(radians($lat)) * sin(radians(latitude))))";

            $query->select('charging_stations.*')
                ->selectRaw($haversine.' AS distance')
                ->whereRaw($haversine.' <= '.$radius)
                ->orderBy('distance');
        }

        $perPage = $request->integer('per_page', 50);
        $page = $request->integer('page', 1);

        // Tiebreaker paginasi stabil: tanpa ORDER BY eksplisit (jalur tanpa
        // lat/lng/radius), urutan baris LIMIT/OFFSET bisa berubah di antara
        // request halaman → satu baris muncul di dua halaman (drift) → klien
        // mengakumulasi duplikat (crash iOS "Duplicate values for key",
        // 2026-11-30). ORDER BY id menjamin tiap halaman deterministik.
        $query->orderBy('id');

        $locations = $query->paginate($perPage, ['*'], 'page', $page);

        // toResponse → JsonResponse (payload array utk jalur cache; lihat
        // servingCacheKey/buildIndexResponse pemanggil).
        return SpkluLocationResource::collection($locations)
            ->additional([
                'status' => 'success',
                'meta' => array_merge($markers, [
                'data_version' => SpkluServing::computeDataVersion(),
                ]),
            ])
            ->toResponse($request);
    }

    /**
     * Manifest sinkron ringan (< 1 KB) — dibandingkan klien dengan marker
     * lokal untuk memutuskan perlu delta/full fetch atau tidak.
     */
    public function syncManifest()
    {
        return response()->json([
            'status' => 'success',
            'data' => SpkluServing::computeSyncMarkers(),
        ]);
    }

    /**
     * Map filter speed id (dipakai mobile: "medium"/"fast"/"ultra_fast") ke
     * label type_charge verbatim ESDM yang tersimpan di canonical.
     */
    private function expandTypeChargeFilter(string $typeCharge): array
    {
        $map = [
            // REVISI 2026-12-07: tier "slow" terpisah (Type 2 / AC ≤7 kW) —
            // selaras dgn SpkluFilterConfig.normalizeSpeedId di mobile.
            'slow' => ['Slow Charging'],
            'medium' => ['Medium Charging'],
            'standard' => ['Medium Charging'],
            'fast' => ['Fast Charging'],
            'ultrafast' => ['Ultra Fast Charging'],
            'ultra_fast' => ['Ultra Fast Charging'],
        ];

        return $map[strtolower(trim($typeCharge))] ?? [$typeCharge];
    }

    public function show($id)
    {
        // Komposisi SAMA dengan index (REVISI 2026-12-06): dulu show() menggate
        // ke source = serving_source saja, sehingga detail 404 untuk semua
        // station fetch provider (voltron/terra/igreen/hvt/...) padahal index
        // menyajikannya (R1b spec kurasi 2026-12-01: fetch native selalu
        // dilayani). baseQuery() membawa eager load chargerBoxes+provider yang
        // sama dengan sebelumnya.
        $location = SpkluServing::baseQuery()->findOrFail($id);

        return SpkluLocationResource::make($location)
            ->additional(['status' => 'success']);
    }

    public function metaFilters()
    {
        $provinces = ChargingStation::select('provinsi')
            ->where('source', config('spklu.serving_source'))
            ->whereNotNull('provinsi')
            ->distinct()
            ->orderBy('provinsi')
            ->pluck('provinsi');

        $chargeTypes = ChargingStation::select('type_charge')
            ->where('source', config('spklu.serving_source'))
            ->whereNotNull('type_charge')
            ->distinct()
            ->orderBy('type_charge')
            ->pluck('type_charge');

        $kategoriTol = ChargingStation::select('kategori_tol')
            ->where('source', config('spklu.serving_source'))
            ->whereNotNull('kategori_tol')
            ->distinct()
            ->orderBy('kategori_tol')
            ->pluck('kategori_tol');

        $kategoriLokasi = ChargingStation::select('kategori_lokasi')
            ->where('source', config('spklu.serving_source'))
            ->whereNotNull('kategori_lokasi')
            ->distinct()
            ->orderBy('kategori_lokasi')
            ->pluck('kategori_lokasi');

        return response()->json([
            'status' => 'success',
            'data' => [
                'provinces' => $provinces,
                'charge_types' => $chargeTypes->values(),
                'kategori_tol' => $kategoriTol->values(),
                'kategori_lokasi' => $kategoriLokasi->values(),
                'data_version' => SpkluServing::computeDataVersion(),
            ],
        ]);
    }
}
