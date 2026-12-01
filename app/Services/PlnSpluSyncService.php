<?php

namespace App\Services;

use App\Models\PlnSpluPoint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ingest snapshot pln_splu (data/spklu_points_pln_splu.json) ke STAGING
 * ber-approval. Berbeda dari adaptor fetch lain:
 *  - TANPA prune: registry titik kumulatif — titik yang hilang dari
 *    snapshot tetap tersimpan (arsip kurasi).
 *  - Baris baru selalu 'pending' (jejak kurasi lama); baris yang sudah
 *    ber-status hanya dapat update konten (status + metadata dipertahankan).
 *  - Hydration terpisah (hydrateCanonical) — SEMUA titik valid masuk
 *    kanonik (REVISI 2026-12-01); filter per provider terjadi di serving
 *    (SpkluServing::applyComposition), bukan di hydration.
 */
class PlnSpluSyncService
{
    public function __construct(private readonly CanonicalStationHydrateService $hydrateService) {}

    /**
     * @return array{imported: int, updated: int, jumlah: int, baseline: int}
     */
    public function importStaging(array $snapshot): array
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
                || trim((string) $point['external_id']) === ''
                || mb_strlen((string) $point['external_id']) > 64
            ) {
                throw ValidationException::withMessages([
                    "points.$i" => 'titik tidak valid (butuh external_id ≤64 char, nama, lat/lng numerik).',
                ]);
            }
        }

        $baseline = PlnSpluPoint::count();
        $ratio = (float) config('spklu.pln_splu_gate_ratio', 0.8);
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

        $stats = ['imported' => 0, 'updated' => 0, 'jumlah' => count($points), 'baseline' => $baseline];

        DB::connection('ev')->transaction(function () use ($points, $diambil, &$stats): void {
            foreach ($points as $point) {
                $externalId = trim((string) $point['external_id']);
                $payload = [
                    'nama' => trim((string) $point['nama']),
                    'alamat' => $point['alamat'] ?? null,
                    'kota' => $point['kota'] ?? null,
                    'provinsi' => $point['provinsi'] ?? null,
                    'latitude' => (float) $point['lat'],
                    'longitude' => (float) $point['lng'],
                    'operator' => $point['operator'] ?? null,
                    'status' => $point['status'] ?? null,
                    'jumlah_poin' => (int) ($point['jumlah_poin'] ?? count($point['konektor'] ?? [])),
                    'konektor' => array_values((array) ($point['konektor'] ?? [])),
                    'raw_payload' => $point,
                    'diambil_pada' => $diambil,
                ];

                $existing = PlnSpluPoint::query()->where('external_id', $externalId)->first();
                if ($existing === null) {
                    $payload += [
                        'external_id' => $externalId,
                        'status_persetujuan' => PlnSpluPoint::STATUS_PENDING,
                    ];
                    PlnSpluPoint::create($payload);
                    $stats['imported']++;
                } else {
                    // Konten saja — status kurasi & metadata tidak disentuh.
                    $existing->update($payload);
                    $stats['updated']++;
                }
            }
        });

        return $stats;
    }

    public function hydrateCanonical(): array
    {
        return $this->hydrateService->hydrateFromPlnSplu();
    }

    /** Satu chain untuk command & endpoint: import staging → hydrate canonical. */
    public function sync(array $snapshot): array
    {
        return ['import' => $this->importStaging($snapshot), 'hydrate' => $this->hydrateCanonical()];
    }
}
