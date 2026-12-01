<?php

namespace App\Services;

use App\Models\ChargingStation;
use App\Models\PlnSpluOperatorMatch;

/**
 * Match kembaran: baris fetch (SOURCES_FETCH) ↔ baris pln_splu, haversine
 * ≤ radius + similar_text ≥ threshold. Match disimpan SEMUA operator —
 * baru efektif men-exclude pln_splu saat operatornya di-toggle approved
 * (tabel operator_data_disetujui, dilihat SpkluServing).
 */
class PlnSpluOperatorMatchService
{
    private const CANDIDATE_LIMIT = 5;

    public function __construct(private readonly GeoVerificationService $geo) {}

    /**
     * @return array{matched: int, operators: int}
     */
    public function match(int $radiusM = 150, int $simPct = 85): array
    {
        PlnSpluOperatorMatch::query()->delete();

        $fetchRows = ChargingStation::query()
            ->whereIn('source', CanonicalStationHydrateService::SOURCES_FETCH)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['id', 'nama_lokasi', 'latitude', 'longitude', 'nama_badan_usaha', 'provider_name']);

        $matched = 0;
        $operators = [];

        foreach ($fetchRows as $fetch) {
            $operator = trim((string) ($fetch->nama_badan_usaha ?: $fetch->provider_name));
            if ($operator === '' || $operator === 'UNKNOWN') {
                continue;
            }

            $haversine = $this->haversineExpression((float) $fetch->latitude, (float) $fetch->longitude);

            $kandidat = ChargingStation::query()
                ->select('id', 'source_station_id', 'nama_lokasi', 'latitude', 'longitude')
                ->selectRaw($haversine.' AS distance')
                ->where('source', CanonicalStationHydrateService::SOURCE_PLN_SPLU)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->whereRaw($haversine.' <= ?', [$radiusM / 1000])
                ->orderBy('distance')
                ->limit(self::CANDIDATE_LIMIT)
                ->get();

            foreach ($kandidat as $k) {
                $jarakM = $this->geo->distanceM(
                    (float) $fetch->latitude, (float) $fetch->longitude,
                    (float) $k->latitude, (float) $k->longitude,
                );

                similar_text(
                    $this->normalize($fetch->nama_lokasi),
                    $this->normalize($k->nama_lokasi),
                    $persen
                );
                $sim = (int) round($persen);
                if ($jarakM > $radiusM || $sim < $simPct) {
                    continue;
                }

                PlnSpluOperatorMatch::updateOrCreate([
                    'pln_splu_external_id' => (string) $k->source_station_id,
                    'charging_station_id' => $fetch->id,
                ], [
                    'operator' => $operator, 'distance_m' => $jarakM, 'similarity_pct' => $sim,
                ]);
                $matched++;
                $operators[$operator] = true;

                break; // satu fetch ↔ satu pln_splu terbaik (terdekat)
            }
        }

        return ['matched' => $matched, 'operators' => count($operators)];
    }

    /** Haversine (km) SQL expression — pola PlnEsdmMatchService. */
    private function haversineExpression(float $lat, float $lng): string
    {
        return sprintf(
            '(6371 * acos(cos(radians(%.8f)) * cos(radians(latitude)) * cos(radians(longitude) - radians(%.8f)) + sin(radians(%.8f)) * sin(radians(latitude))))',
            $lat, $lng, $lat
        );
    }

    private function normalize(?string $nama): string
    {
        $s = strtoupper(trim((string) $nama));

        // Strip prefix dalam kurung di awal: "(BRAND) Rest" → "Rest".
        $s = preg_replace('/^\([^)]*\)\s*/', '', $s) ?? $s;
        // Strip prefix kata generik SPKLU / SPBU di awal.
        $s = preg_replace('/^\s*(SPKLU|SPBU)\b\s*/i', '', $s) ?? $s;
        // Strip suffix watt + opsi urutan: " 22 kW", " 7,4 kW (1)".
        $s = preg_replace('/\s+\d+(?:[.,]\d+)?\s*KW(?:\s*\(\d+\))?\s*$/i', '', $s) ?? $s;
        // Alnum-only + collapse spaces.
        $s = preg_replace('/[^A-Z0-9]+/', ' ', $s) ?? '';
        $s = trim(preg_replace('/\s+/', ' ', $s) ?? '');

        return $s;
    }
}
