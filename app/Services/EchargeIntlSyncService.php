<?php

namespace App\Services;

use App\Models\EchargeIntlPoint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ingest snapshot hasil fetch E-Charge International
 * (data/spklu_points_echarge_intl.json) ke tabel adaptor echarge_intl_points,
 * lalu hydrate ke kanonik. SATU jantung dua pintu: command
 * `spklu:sync-echarge-intl` (CLI manual) dan endpoint POST
 * /api/v1/internal/spklu/echarge-intl-import (otomatis dari runner pipeline).
 *
 * Replace-semantics: snapshot adalah kebenaran penuh — titik yang hilang dari
 * snapshot dihapus. Sanity gate: diterima < echarge_intl_gate_ratio × baseline
 * aktif → tolak, tidak ada perubahan apa pun. external_id STRING
 * (chargingStationId numerik dari API E-Charge).
 */
class EchargeIntlSyncService
{
    public function __construct(private readonly CanonicalStationHydrateService $hydrateService) {}

    /**
     * @param  array{metadata?: array<string, mixed>, points?: array<int, mixed>}  $snapshot
     * @return array{imported: int, updated: int, pruned: int, jumlah: int, baseline: int}
     */
    public function import(array $snapshot): array
    {
        $points = $snapshot['points'] ?? null;
        if (! is_array($points) || $points === []) {
            throw ValidationException::withMessages([
                'points' => 'snapshot tanpa points[] — import ditolak.',
            ]);
        }

        foreach ($points as $i => $point) {
            if (! is_array($point)
                || ! isset($point['external_id'], $point['nama'], $point['lat'], $point['lng'])
                || ! is_numeric($point['lat']) || ! is_numeric($point['lng'])
                || ! is_string($point['external_id']) || trim($point['external_id']) === ''
            ) {
                throw ValidationException::withMessages([
                    "points.$i" => 'titik tidak valid (butuh external_id string non-kosong, nama, lat/lng numerik).',
                ]);
            }
        }

        // Baseline dihitung SEBELUM replace — gate melindungi dataset aktif.
        $baseline = EchargeIntlPoint::count();
        $ratio = (float) config('spklu.echarge_intl_gate_ratio', 0.8);
        if ($baseline > 0 && count($points) < (int) floor($baseline * $ratio)) {
            throw ValidationException::withMessages([
                'points' => sprintf(
                    'sanity gate: diterima %d titik < %d%% × baseline %d — import ditolak.',
                    count($points), (int) round($ratio * 100), $baseline
                ),
            ]);
        }

        $diambil = isset($snapshot['metadata']['diambil_pada'])
            ? Carbon::parse($snapshot['metadata']['diambil_pada'])
            : now();

        $stats = ['imported' => 0, 'updated' => 0, 'pruned' => 0, 'jumlah' => count($points), 'baseline' => $baseline];
        $ids = [];

        DB::connection('ev')->transaction(function () use ($points, $diambil, &$stats, &$ids): void {
            foreach ($points as $point) {
                $externalId = trim((string) $point['external_id']);
                $payload = [
                    'nama' => trim((string) $point['nama']),
                    'alamat' => $point['alamat'] ?? null,
                    'kota' => $point['kota'] ?? null,
                    'provinsi' => $point['provinsi'] ?? null,
                    'latitude' => (float) $point['lat'],
                    'longitude' => (float) $point['lng'],
                    'operator' => $point['operator'] ?? 'E-Charge International',
                    'status' => $point['status'] ?? null,
                    'jumlah_poin' => (int) ($point['jumlah_poin'] ?? count($point['konektor'] ?? [])),
                    'konektor' => array_values((array) ($point['konektor'] ?? [])),
                    'raw_payload' => $point,
                    'diambil_pada' => $diambil,
                ];

                $existing = EchargeIntlPoint::query()->where('external_id', $externalId)->first();
                if ($existing === null) {
                    $payload['external_id'] = $externalId;
                    EchargeIntlPoint::create($payload);
                    $stats['imported']++;
                } else {
                    $existing->update($payload);
                    $stats['updated']++;
                }
                $ids[] = $externalId;
            }

            $stats['pruned'] = EchargeIntlPoint::query()->whereNotIn('external_id', $ids)->delete();
        });

        return $stats;
    }

    /** Delegasi hydrate ke kanonik — dipisah agar test import fokus. */
    public function hydrate(): array
    {
        return $this->hydrateService->hydrateFromEchargeIntl();
    }

    /** Satu chain untuk command & endpoint: import → hydrate. */
    public function sync(array $snapshot): array
    {
        return ['import' => $this->import($snapshot), 'hydrate' => $this->hydrate()];
    }
}
