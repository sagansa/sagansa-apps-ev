<?php

namespace App\Services;

use App\Models\ProviderPoint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ingest snapshot generik provider fetch (jalur provider_points, spec
 * 2026-12-04) ke staging provider_points, lalu hydrate ke kanonik. SATU
 * kelas untuk semua source di whitelist spklu.provider_sources_generic;
 * HVT pengguna pertama. Provider lama (voltron dkk.) tetap di jalur
 * SyncService per-provider masing-masing.
 *
 * Replace-semantics: snapshot adalah kebenaran penuh per source — titik
 * yang hilang dari snapshot dihapus. Sanity gate ratio per-source
 * (spklu.provider_gate_ratios, default 0.8) — pola VoltronSyncService.
 * Beda sadar dari jalur lama: external_id string non-kosong ≤64 char
 * (HVT memakai hex 24 karakter), bukan int positif.
 */
class ProviderSnapshotSyncService
{
    public function __construct(
        private readonly CanonicalStationHydrateService $hydrateService,
        private readonly string $source,
    ) {
        // Guard lapis kedua: controller whitelist duluan (422), tapi caller
        // internal lain (artisan, job) tidak lewat controller — tanpa ini
        // source apa pun bisa auto-create Provider. Controller tidak berubah.
        if (! in_array($source, (array) config('spklu.provider_sources_generic', []), true)) {
            throw new \InvalidArgumentException("source tidak dikenal di jalur generik: {$source}");
        }
    }

    /**
     * @param  array{metadata?: array<string, mixed>, points?: array<int, mixed>}  $snapshot
     * @return array{imported: int, updated: int, pruned: int, excluded: int, jumlah: int, baseline: int}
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
            $externalId = is_array($point) && isset($point['external_id'])
                ? trim((string) $point['external_id']) : '';
            if (! is_array($point)
                || $externalId === '' || mb_strlen($externalId) > 64
                || trim((string) ($point['nama'] ?? '')) === ''
                || ! is_numeric($point['lat'] ?? null)
                || ! is_numeric($point['lng'] ?? null)
            ) {
                throw ValidationException::withMessages([
                    "points.$i" => 'titik tidak valid (butuh external_id non-kosong ≤64 char, nama, lat/lng numerik).',
                ]);
            }
        }

        // Filter operator per-source (spklu.provider_source_operator_filters;
        // keputusan 2026-12-14): mypertamina multi-brand — hanya PERTAMINA
        // yang di-ingest, brand lain sudah tercakup snapshot provider
        // masing-masing. Titik di luar allowlist dibuang SEBELUM gate agar
        // baseline membandingkan angka sejenis; ejaan allowlist &
        // operator sama-sama lowercase-trim. Source tanpa entri tidak
        // berubah perilaku.
        $allowlist = array_map(
            fn (string $op) => mb_strtolower(trim($op)),
            (array) config("spklu.provider_source_operator_filters.{$this->source}", [])
        );
        $excluded = 0;
        if ($allowlist !== []) {
            $points = array_values(array_filter(
                $points,
                function (array $point) use ($allowlist, &$excluded): bool {
                    $operator = mb_strtolower(trim((string) ($point['operator'] ?? '')));
                    if (in_array($operator, $allowlist, true)) {
                        return true;
                    }
                    $excluded++;

                    return false;
                }
            ));
            if ($points === []) {
                throw ValidationException::withMessages([
                    'points' => 'semua titik di luar allowlist operator — import ditolak.',
                ]);
            }
        }

        // MyWULING list aggregates several catalog categories; only Dealer
        // locations belong in this provider source. Missing IDs fail closed.
        if ($this->source === 'mywuling') {
            $dealerCategoryId = (string) config('spklu.mywuling_dealer_category_id', '2');
            $points = array_values(array_filter(
                $points,
                function (array $point) use ($dealerCategoryId, &$excluded): bool {
                    $mywuling = $point['mywuling'] ?? null;
                    $sortId = is_array($mywuling) ? ($mywuling['charging_sort'] ?? null) : null;
                    $sortId = is_string($sortId) || is_int($sortId)
                        ? trim((string) $sortId)
                        : null;
                    if ($sortId === $dealerCategoryId) {
                        return true;
                    }
                    $excluded++;

                    return false;
                }
            ));
            if ($points === []) {
                throw ValidationException::withMessages([
                    'points' => sprintf(
                        'tidak ada titik kategori Dealer (charging_sort=%s) — import ditolak.',
                        $dealerCategoryId
                    ),
                ]);
            }
        }

        // Baseline dihitung SEBELUM replace — gate melindungi dataset aktif.
        $baseline = ProviderPoint::query()->where('source', $this->source)->count();
        $ratio = (float) config("spklu.provider_gate_ratios.{$this->source}", 0.8);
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

        $stats = ['imported' => 0, 'updated' => 0, 'pruned' => 0, 'excluded' => $excluded, 'jumlah' => count($points), 'baseline' => $baseline];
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
                    'operator' => $point['operator'] ?? null,
                    'status' => $point['status'] ?? null,
                    'jumlah_poin' => (int) ($point['jumlah_poin'] ?? count($point['konektor'] ?? [])),
                    'konektor' => array_values((array) ($point['konektor'] ?? [])),
                    'raw_payload' => $point,
                    'diambil_pada' => $diambil,
                ];

                $existing = ProviderPoint::query()
                    ->where('source', $this->source)
                    ->where('external_id', $externalId)
                    ->first();
                if ($existing === null) {
                    ProviderPoint::create($payload + [
                        'source' => $this->source,
                        'external_id' => $externalId,
                    ]);
                    $stats['imported']++;
                } else {
                    $existing->update($payload);
                    $stats['updated']++;
                }
                $ids[] = $externalId;
            }

            $stats['pruned'] = ProviderPoint::query()
                ->where('source', $this->source)
                ->whereNotIn('external_id', $ids)
                ->delete();
        });

        return $stats;
    }

    /** Delegasi hydrate ke kanonik — dipisah agar test import tanpa hydrate. */
    public function hydrate(): array
    {
        return $this->hydrateService->hydrateFromProviderSnapshot($this->source);
    }

    /** Satu chain untuk command & endpoint: import → hydrate. */
    public function sync(array $snapshot): array
    {
        return ['import' => $this->import($snapshot), 'hydrate' => $this->hydrate()];
    }
}
