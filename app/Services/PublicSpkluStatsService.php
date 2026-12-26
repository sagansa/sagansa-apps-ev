<?php

namespace App\Services;

use App\Models\ChargingStation;
use App\Models\Provider;
use App\Support\SpkluServing;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Angka publik homepage (stat rail): lokasi, charging, provider.
 *
 * Sumber kebenaran = komposisi serving (SpkluServing) yang sama dengan peta
 * aplikasi — BUKAN tabel legacy spklu_locations (precedent:
 * ProviderController::index, keputusan "angka basi" 2026-12-01). Payload
 * di-cache 10 menit dengan key memuat serving_source; query gagal → payload
 * nol + Log::warning, homepage tetap 200.
 *
 * Konektor dihitung dari DUA sumber tanpa tumpang tindih:
 *  1. baris charging_station_connectors (plug individual — pola ESDM);
 *  2. charger box TANPA baris konektor, dihitung dari jumlah_konektor-nya
 *     (pola provider fetch; `nama` box = nama konektor, mis. "CCS2").
 */
class PublicSpkluStatsService
{
    public const CACHE_PREFIX = 'spklu.public_stats.v1.';

    public const CACHE_TTL_MINUTES = 10;

    /** Urutan tampil kategori konektor = urutan di UI (spec §Normalisasi). */
    private const CONNECTOR_TYPE_LABELS = [
        'type2' => 'Type 2 (AC)',
        'ccs2' => 'CCS2',
        'ccs1' => 'CCS1',
        'chademo' => 'CHAdeMO',
        'gbt' => 'GB/T',
        'dc' => 'DC',
        'other' => 'Lainnya',
    ];

    /** Label tier kecepatan (verbatim canonical) → key bucket. */
    private const TIER_KEYS = [
        'slow' => 'slow',
        'Slow Charging' => 'slow',
        'medium' => 'medium',
        'standard' => 'medium',
        'Medium Charging' => 'medium',
        'fast' => 'fast',
        'Fast Charging' => 'fast',
        'ultra_fast' => 'ultra_fast',
        'ultrafast' => 'ultra_fast',
        'Ultra Fast Charging' => 'ultra_fast',
    ];

    /** Key bucket tier → label tampil, urutan tetap (spec §Batasan data). */
    private const TIER_LABELS = [
        'slow' => 'Slow Charging',
        'medium' => 'Medium Charging',
        'fast' => 'Fast Charging',
        'ultra_fast' => 'Ultra Fast Charging',
        'other' => 'Lainnya',
    ];

    public function summary(): array
    {
        $key = self::CACHE_PREFIX.config('spklu.serving_source');

        try {
            return Cache::remember($key, now()->addMinutes(self::CACHE_TTL_MINUTES), fn () => $this->compute());
        } catch (Throwable $e) {
            Log::warning('public-stats: cache gagal, hitung langsung', ['error' => $e->getMessage()]);

            try {
                return $this->compute();
            } catch (Throwable $e) {
                Log::warning('public-stats: gagal menghitung angka publik', ['error' => $e->getMessage()]);

                return self::emptySummary();
            }
        }
    }

    /** Payload fallback bila query stats gagal — homepage tetap 200. */
    private static function emptySummary(): array
    {
        return [
            'locations' => 0,
            'charging' => 0,
            'charging_types' => [],
            'charging_tiers' => [],
            'provider_count' => 0,
            'providers' => [],
            'generated_at' => now()->toISOString(),
        ];
    }

    /** Angka exact dengan pemisah ribuan sesuai locale (spec §Pita statistik). */
    public function format(int $value): string
    {
        $separator = app()->getLocale() === 'id' ? '.' : ',';

        return number_format($value, 0, ',', $separator);
    }

    public function compute(): array
    {
        $serving = SpkluServing::servingStationQuery();
        $charging = $this->chargingStats($serving->select('id')->toBase());

        return [
            'locations' => (int) SpkluServing::servingStationQuery()->count(),
            'charging' => $charging['total'],
            'charging_types' => $charging['types'],
            'charging_tiers' => $this->tierBreakdown(),
            'provider_count' => count($this->providers()),
            'providers' => $this->providers(),
            'generated_at' => now()->toISOString(),
        ];
    }

    /**
     * Total konektor + rincian per tipe. Total = granular + box, diambil dari
     * SATU pass yang sama agar tidak bisa saling silang.
     *
     * @return array{total: int, types: list<array{key: string, label: string, count: int}>}
     */
    private function chargingStats(QueryBuilder $servingIds): array
    {
        $db = (new ChargingStation())->getConnection();

        $counts = [];

        $granular = $db->table('charging_station_connectors as k')
            ->join('charging_station_chargers as ch', 'ch.id', '=', 'k.charger_id')
            ->joinSub($servingIds, 'serving', 'serving.id', '=', 'ch.station_id')
            ->selectRaw('k.nama_konektor AS nama, COUNT(*) AS jumlah')
            ->groupBy('k.nama_konektor')
            ->get();
        foreach ($granular as $row) {
            $key = $this->connectorTypeKey($row->nama);
            $counts[$key] = ($counts[$key] ?? 0) + (int) $row->jumlah;
        }

        $boxes = $db->table('charging_station_chargers as ch')
            ->joinSub($servingIds, 'serving', 'serving.id', '=', 'ch.station_id')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('charging_station_connectors as k')
                    ->whereColumn('k.charger_id', 'ch.id');
            })
            ->selectRaw('ch.nama AS nama, SUM(ch.jumlah_konektor) AS jumlah')
            ->groupBy('ch.nama')
            ->get();
        foreach ($boxes as $row) {
            $key = $this->connectorTypeKey($row->nama);
            $counts[$key] = ($counts[$key] ?? 0) + (int) $row->jumlah;
        }

        $total = array_sum($counts);

        // Jaring pengaman drift: rollup denormalized harus sama dengan hasil
        // granular. Selisih dicatat, bukan di-throw — angka granular menang.
        $rollup = (int) SpkluServing::servingStationQuery()->sum('total_konektor');
        if ($rollup !== $total) {
            Log::warning('public-stats: total konektor granular vs rollup berbeda', [
                'granular' => $total,
                'rollup' => $rollup,
            ]);
        }

        $types = [];
        foreach (self::CONNECTOR_TYPE_LABELS as $key => $label) {
            if (($counts[$key] ?? 0) > 0) {
                $types[] = ['key' => $key, 'label' => $label, 'count' => $counts[$key]];
            }
        }

        return ['total' => $total, 'types' => $types];
    }

    /**
     * Rincian tier kecepatan — per STASIUN serving (bukan konektor), karena
     * type_charge tersedia untuk seluruh sumber (spec §Batasan data).
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    private function tierBreakdown(): array
    {
        $rows = SpkluServing::servingStationQuery()
            ->selectRaw("COALESCE(type_charge, '') AS tier, COUNT(*) AS jumlah")
            ->groupBy('type_charge')
            ->pluck('jumlah', 'tier');

        $bucketed = [];
        foreach ($rows as $tier => $jumlah) {
            $key = self::TIER_KEYS[$tier] ?? 'other';
            $bucketed[$key] = ($bucketed[$key] ?? 0) + (int) $jumlah;
        }

        $hasil = [];
        foreach (self::TIER_LABELS as $key => $label) {
            if (($bucketed[$key] ?? 0) > 0) {
                $hasil[] = ['key' => $key, 'label' => $label, 'count' => $bucketed[$key]];
            }
        }

        return $hasil;
    }

    /**
     * Provider aktif dengan ≥1 stasiun serving — semantik SAMA dengan
     * ProviderController::index (status=1 + provider_id ada di komposisi).
     *
     * @return list<array{id: string, name: string, logo: string, web: ?string, google: ?string, ios: ?string, location_count: int, charger_count: int}>
     */
    private function providers(): array
    {
        $counts = SpkluServing::servingStationQuery()
            ->whereNotNull('provider_id')
            ->selectRaw('provider_id, COUNT(*) AS lokasi, COALESCE(SUM(total_charger), 0) AS charger')
            ->groupBy('provider_id')
            ->get();

        if ($counts->isEmpty()) {
            return [];
        }

        $providers = Provider::query()
            ->where('status', 1)
            ->whereIn('id', $counts->pluck('provider_id'))
            ->orderBy('name')
            ->get()
            ->keyBy('id');

        return $counts
            ->map(function ($row) use ($providers) {
                $provider = $providers->get($row->provider_id);
                if ($provider === null) {
                    return null;
                }

                return [
                    'id' => $provider->id,
                    'name' => $provider->name,
                    'logo' => (string) $provider->logo,
                    'web' => $provider->web,
                    'google' => $provider->google,
                    'ios' => $provider->ios,
                    'location_count' => (int) $row->lokasi,
                    'charger_count' => (int) $row->charger,
                ];
            })
            ->filter()
            ->sortByDesc('location_count')
            ->values()
            ->all();
    }

    /** Normalisasi nama konektor → key kategori (spec §Normalisasi, urutan cek penting). */
    private function connectorTypeKey(?string $nama): string
    {
        $nama = mb_strtolower(trim((string) $nama));

        if ($nama === '') {
            return 'other';
        }
        if (str_contains($nama, 'chademo')) {
            return 'chademo';
        }
        if (str_contains($nama, 'ccs1')) {
            return 'ccs1';
        }
        if (str_contains($nama, 'ccs')) {
            return 'ccs2';
        }
        if (str_contains($nama, 'gbt') || str_contains($nama, 'gb/t') || str_contains($nama, 'gb t')) {
            return 'gbt';
        }
        if (str_contains($nama, 'tipe 2') || str_contains($nama, 'type 2') || preg_match('/\bac\b|\bac\s*\(/', $nama)) {
            return 'type2';
        }
        if (str_contains($nama, 'dc') || str_contains($nama, 'gte')) {
            return 'dc';
        }

        return 'other';
    }
}
