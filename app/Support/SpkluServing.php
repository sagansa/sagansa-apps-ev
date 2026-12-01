<?php

namespace App\Support;

use App\Models\ChargingStation;
use App\Models\OperatorDataDisetujui;
use App\Models\PlnSpluOperatorMatch;
use App\Services\CanonicalStationHydrateService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Shared query & marker helpers untuk SPKLU serving.
 *
 * Dipakai oleh SpkluLocationController (API) dan ExportAppSeed (seed generator)
 * agar query & marker identik — tidak ada drift format antar sumber.
 *
 * Komposisi serving (applyComposition) dipakai baseQuery + markers +
 * data_version SEKALIGUS — marker count selalu = baris tersaji (jaring
 * pengaman delta-below-count klien tidak terpicu palsu).
 */
class SpkluServing
{
    /**
     * Komposisi kanonik yang di-serving mobile:
     *   sumber utama (config spklu.serving_source, default pln) MINUS slice
     *   prefix master yang di-override data fetch provider (config
     *   spklu.pln_slice_prefixes, mis. "(VOLTRON)", "(TERRA CHARGE)"),
     *   PLUS stasiun hasil adaptor fetch (source='voltron' dst.),
     *   MINUS esdm (gate config), MINUS gate per provider (REVISI
     *   2026-12-01): pln_splu + fetch hanya dilayani bila provider-nya
     *   di-approve (operator_data_disetujui); master 'pln' exempt,
     *   MINUS kembaran pln_splu ter-match ke operator ter-approve.
     */
    public static function applyComposition(Builder $query): Builder
    {
        $serving = config('spklu.serving_source');
        $prefixes = (array) config('spklu.pln_slice_prefixes', []);

        $hasil = $query->where(function ($q) use ($serving, $prefixes) {
            $q->where(function ($utama) use ($serving, $prefixes) {
                $utama->where('source', $serving);
                foreach ($prefixes as $prefix) {
                    $utama->where('nama_lokasi', 'not like', $prefix.'%');
                }
            });
            foreach (CanonicalStationHydrateService::SOURCES_FETCH as $sumberFetch) {
                $q->orWhere('source', $sumberFetch);
            }
        });

        // ESDM keluar dari serving sampai proses pemeriksaan data selesai
        // (reversible via config; data tidak dihapus).
        if (! config('spklu.esdm_in_serving', false)) {
            $hasil->where('source', '!=', CanonicalStationHydrateService::SOURCE_ESDM);
        }

        // Guard migrasi: bila tabel kurasi belum ada (kode ter-deploy sebelum
        // `php artisan migrate`), lewati gate & presedensi — jangan 500-kan serving.
        if (! Schema::connection('ev')->hasTable('operator_data_disetujui')) {
            return $hasil;
        }

        $operatorDisetujui = OperatorDataDisetujui::query()->pluck('operator_name');

        // Gate per provider (REVISI 2026-12-01 — kurasi PER PROVIDER): baris
        // source pln_splu + fetch hanya dilayani bila provider_name-nya
        // di-approve. Master legacy ('pln') dikecualikan dari gate — view
        // transisi tetap terlihat sampai flip serving_source. Belum ada
        // provider disetujui → pln_splu + fetch disembunyikan SELURUHNYA
        // (curation-first); sumber lain (esdm bila mode-nya dibuka) tetap
        // kena komposisi lama.
        $sumberKurasi = array_merge(
            [CanonicalStationHydrateService::SOURCE_PLN_SPLU],
            CanonicalStationHydrateService::SOURCES_FETCH
        );
        if ($operatorDisetujui->isNotEmpty()) {
            $hasil->where(function ($q) use ($operatorDisetujui, $sumberKurasi) {
                $q->whereNotIn('source', $sumberKurasi)
                    ->orWhere(function ($kurasi) use ($operatorDisetujui, $sumberKurasi) {
                        $kurasi->whereIn('source', $sumberKurasi)
                            ->whereIn('provider_name', $operatorDisetujui);
                    });
            });
        } else {
            $hasil->whereNotIn('source', $sumberKurasi);
        }

        // Presedensi operator: kembaran pln_splu yang ter-match ke operator
        // fetch yang datanya SUDAH disetujui di-exclude — baris fetch menang
        // (dedup di antara provider yang di-approve).
        if ($operatorDisetujui->isNotEmpty()) {
            $terMatch = PlnSpluOperatorMatch::query()
                ->whereIn('operator', $operatorDisetujui)
                ->pluck('pln_splu_external_id');

            if ($terMatch->isNotEmpty()) {
                $hasil->where(function ($q) use ($terMatch) {
                    $q->where('source', '!=', CanonicalStationHydrateService::SOURCE_PLN_SPLU)
                        ->orWhereNotIn('source_station_id', $terMatch);
                });
            }
        }

        return $hasil;
    }

    /**
     * Base query SPKLU — tanpa filter user (search, provinsi, radius, dst).
     * Dipakai SpkluLocationController::index() (filter user ditambahkan
     * di atasnya) dan ExportAppSeed (seed generator).
     *
     * @return Builder<ChargingStation>
     */
    public static function baseQuery(): Builder
    {
        return self::applyComposition(
            ChargingStation::with(['chargerBoxes.connectors', 'provider'])
        )
            ->whereNotNull('latitude')
            ->whereNotNull('longitude');
    }

    /**
     * Marker sinkronisasi delta klien — hanya berubah saat ada penambahan/
     * penghapusan lokasi atau edit master data (bukan perubahan status
     * availabilitas). Nilai timestamp dari DB (naive UTC) di-normalize ke
     * ISO-8601 UTC.
     *
     * Filter komposisi SAMA dengan [baseQuery] (applyComposition) dan filter
     * koordinat not-null juga SAMA — count harus sama dengan jumlah baris
     * yang benar-benar disajikan/di-seed, kalau tidak jaring pengaman
     * delta-below-count klien memicu full fetch permanen saat ada baris
     * ber-koordinat null di tabel.
     *
     * Dipindai dari SpkluLocationController::computeSyncMarkers() (baris 136–152).
     *
     * @return array{count: int, max_created_at: string|null, max_updated_at: string|null, data_version: string}
     */
    public static function computeSyncMarkers(): array
    {
        $stats = self::applyComposition(ChargingStation::query())
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->selectRaw('COUNT(*) AS cnt, MAX(created_at) AS max_created, MAX(updated_at) AS max_updated')
            ->first();

        return [
            'count' => (int) ($stats->cnt ?? 0),
            'max_created_at' => $stats->max_created
                ? \Illuminate\Support\Carbon::rawParse($stats->max_created, 'UTC')->toISOString()
                : null,
            'max_updated_at' => $stats->max_updated
                ? \Illuminate\Support\Carbon::rawParse($stats->max_updated, 'UTC')->toISOString()
                : null,
            // Sensor drift identitas dataset (termasuk PENGHAPUSAN baris):
            // md5(count|max_updated) berubah bila ada baris dihapus/ditambah/diedit,
            // bahkan bila marker lain kebetulan tetap. Klien (SpkluRepository)
            // membandingkan dgn SpkluCacheMeta.dataVersion → beda = full fetch
            // (purge ghost station). Tanpa filter lat/lng — probe identitas saja,
            // tapi TETAP memakai komposisi serving (applyComposition) yang sama
            // dgn baseQuery/markers: slice yang di-exclude & titik voltron yang
            // di-include ikut menggeser data_version (full fetch klien).
            'data_version' => self::computeDataVersion(),
        ];
    }

    /**
     * Versi dataset — dipakai mobile utk memutuskan perlu fetch penuh atau tidak.
     * Format: md5(count + '|' + max(updated_at))
     *
     * Tanpa filter lat/lng — probe identitas saja, namun komposisi serving
     * (applyComposition) SAMA dgn [baseQuery] & [computeSyncMarkers] agar
     * perubahan komposisi (slice masuk/keluar, titik fetch baru) terlihat klien.
     *
     * Dipindai dari SpkluLocationController::computeDataVersion() (baris 117–126).
     */
    public static function computeDataVersion(): string
    {
        $stats = self::applyComposition(ChargingStation::query())
            ->selectRaw('COUNT(*) as cnt, MAX(updated_at) as latest')
            ->first();

        $raw = ($stats->cnt ?? 0) . '|' . ($stats->latest ?? '');

        return md5($raw);
    }
}
