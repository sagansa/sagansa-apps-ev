<?php

namespace App\Services;

use App\Models\ChargingStation;
use App\Models\PlnSpluMasterMatch;

/**
 * Match canonical pln (master — kategori_tol/kategori_lokasi/provinsi/kota
 * terisi dari CSV) ↔ canonical pln_splu: haversine ≤ radius + similar_text
 * ≥ threshold. Satu pln_splu hanya menyimpan master TERBAIK (terdekat).
 * Hasilnya dipakai CanonicalStationHydrateService::hydrateFromPlnSplu untuk
 * mewariskan label master ke baris canonical pln_splu.
 */
class PlnSpluMasterMatchService
{
    private const CANDIDATE_LIMIT = 5;

    public function __construct(private readonly GeoVerificationService $geo) {}

    /**
     * Rebuild penuh: hapus semua match lalu ulang (idempoten).
     *
     * @return array{matched: int, masters: int}
     */
    public function match(int $radiusM = 150, int $simPct = 85): array
    {
        PlnSpluMasterMatch::query()->delete();

        $spluRows = ChargingStation::query()
            ->where('source', CanonicalStationHydrateService::SOURCE_PLN_SPLU)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['id', 'source_station_id', 'nama_lokasi', 'latitude', 'longitude']);

        $matched = 0;
        $masters = [];

        foreach ($spluRows as $splu) {
            $haversine = $this->haversineExpression((float) $splu->latitude, (float) $splu->longitude);

            $kandidat = ChargingStation::query()
                ->select('id', 'nama_lokasi', 'latitude', 'longitude')
                ->selectRaw($haversine.' AS distance')
                ->where('source', CanonicalStationHydrateService::SOURCE_PLN)
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->whereRaw($haversine.' <= ?', [$radiusM / 1000])
                ->orderBy('distance')
                ->limit(self::CANDIDATE_LIMIT)
                ->get();

            foreach ($kandidat as $k) {
                $jarakM = $this->geo->distanceM(
                    (float) $splu->latitude, (float) $splu->longitude,
                    (float) $k->latitude, (float) $k->longitude,
                );

                similar_text(
                    $this->normalize($splu->nama_lokasi),
                    $this->normalize($k->nama_lokasi),
                    $persen
                );
                $sim = (int) round($persen);
                if ($jarakM > $radiusM || $sim < $simPct) {
                    continue;
                }

                PlnSpluMasterMatch::create([
                    'pln_splu_external_id' => (string) $splu->source_station_id,
                    'master_station_id' => $k->id,
                    'distance_m' => $jarakM,
                    'similarity_pct' => $sim,
                ]);
                $matched++;
                $masters[$k->id] = true;

                break; // satu pln_splu ↔ satu master terbaik (terdekat)
            }
        }

        return ['matched' => $matched, 'masters' => count($masters)];
    }

    /** Haversine (km) SQL expression — pola PlnSpluOperatorMatchService. */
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

        // Strip prefix dalam kurung di awal: "(PLN) Rest" → "Rest".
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
