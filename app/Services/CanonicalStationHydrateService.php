<?php

namespace App\Services;

use App\Models\ChargingStation;
use App\Models\ChargingStationCharger;
use App\Models\ChargingStationConnector;
use App\Models\EsdmSinggatSpkluStation;
use App\Models\EsdmSinggatStationStatus;
use App\Models\OcmOperatorMatch;
use App\Models\OpenchargemapPoi;
use App\Models\PlnChargerLocation;
use App\Models\PlnChargerLocationDetail;
use App\Models\PlnEsdmStationMatch;
use App\Models\PlnSpluMasterMatch;
use App\Models\PlnSpluPoint;
use App\Models\Provider;
use App\Models\ProviderAlias;
use App\Models\ProviderPoint;
use App\Models\VoltronPoint;
use App\Models\TerraChargePoint;
use App\Models\EchargeIntlPoint;
use App\Models\IgreenPoint;
use App\Models\AristaPoint;
use App\Models\InviPoint;
use App\Models\BuzzIdPoint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hydrate tabel kanonik charging_stations dari source adaptor (ESDM saat ini).
 *
 * Baca raw ESDM yang sudah di-import + di-cleaning, roll-up instalasi menjadi
 * agregat per stasiun, lalu upsert ke charging_stations by (source,
 * source_station_id). Idempoten & re-runnable — source berganti tinggal
 * menambah method hydrate baru (mis. hydrateFromX()).
 *
 * Prinsip:
 *  - type_charge disimpan verbatim dari ESDM ("Medium Charging" dll).
 *  - provider: guess via ScrapeDedupService, fallback nama_badan_usaha raw.
 *  - child charging_station_chargers: replace per station.
 */
class CanonicalStationHydrateService
{
    /**
     * Ukuran chunk hydrate OCM — dataset worldwide ±272 ribu POI TIDAK boleh
     * dimuat sekaligus (memori >1 GB); diproses per batch dgn transaksinya
     * sendiri agar idempoten antar-chunk.
     */
    private readonly int $ocmChunkSize;

    public function __construct(?int $ocmChunkSize = null)
    {
        $this->ocmChunkSize = $ocmChunkSize ?? 500;
    }

    public const SOURCE_ESDM = 'esdm';

    public const SOURCE_PLN = 'pln';

    public const SOURCE_OCM = 'ocm';

    public const SOURCE_VOLTRON = 'voltron';

    public const SOURCE_TERRA_CHARGE = 'terra_charge';

    public const SOURCE_ECHARGE_INTL = 'echarge_intl';

    public const SOURCE_IGREEN = 'igreen';

    public const SOURCE_ARISTA = 'arista';

    public const SOURCE_INVI = 'invi';

    public const SOURCE_BUZZ_ID = 'buzz_id';

    public const SOURCE_PLN_SPLU = 'pln_splu';

    public const SOURCE_HVT = 'hvt';

    /** DayaGreen — konsumen kedua jalur generik (spec 2026-12-04). */
    public const SOURCE_DAYAGREEN = 'dayagreen';

    /** ChargePlus — konsumen ketiga jalur generik (pola dayagreen 2026-12-06). */
    public const SOURCE_CHARGE_PLUS = 'charge_plus';

    /** Astra Otopower — konsumen keempat jalur generik (pola charge_plus 2026-12-06). */
    public const SOURCE_ASTRA_OTOPOWER = 'astra_otopower';

    /** STROOM — konsumen kelima jalur generik (pola astra_otopower 2026-12-06). */
    public const SOURCE_STROOM = 'stroom';

    /** Starvo — konsumen keenam jalur generik (standar HVT 2026-12-14). */
    public const SOURCE_STARVO = 'starvo';

    /** MyPertamina — konsumen ketujuh jalur generik (standar HVT
     *  2026-12-14); multi-brand, hanya titik operator PERTAMINA yang
     *  di-ingest (filter spklu.provider_source_operator_filters). */
    public const SOURCE_MYPERTAMINA = 'mypertamina';

    /** My WULING+ — kategori Dealer saja yang masuk melalui snapshot generik. */
    public const SOURCE_MYWULING = 'mywuling';

    /** Parking+ — snapshot per lokasi dengan beberapa chargepoint/gun. */
    public const SOURCE_PARKING_PLUS = 'parking_plus';

    /** Cazgo — snapshot per lokasi (AC/DC, tarif per kWh, skip 0 charger saat hydrate). */
    public const SOURCE_CAZGO = 'cazgo';

    /** RheCharge — snapshot per unit charger (serialNumber OCPP; AC 22 kW / DC 40 kW). */
    public const SOURCE_RHECHARGE = 'rhecharge';

    /** myHyundai Indonesia — snapshot titik EV (chargepoint per-gun + dealer tanpa gun di-staging saja). */
    public const SOURCE_MYHYUNDAI_ID = 'myhyundai_id';

    /** Toyota Astra — konsumen ke-13 jalur generik (standar HVT 2026-12-22);
     *  katalog situs kampanye tanpa konektor/daya — di-hydrate via exception
     *  spklu.provider_source_catalog_sources, type_charge dari label situs. */
    public const SOURCE_TOYOTA_ASTRA = 'toyota_astra';

    /** Sumber adaptor fetch yang di-serving (lihat SpkluServing::applyComposition). */
    public const SOURCES_FETCH = [self::SOURCE_VOLTRON, self::SOURCE_TERRA_CHARGE, self::SOURCE_ECHARGE_INTL, self::SOURCE_IGREEN, self::SOURCE_ARISTA, self::SOURCE_INVI, self::SOURCE_BUZZ_ID, self::SOURCE_HVT, self::SOURCE_DAYAGREEN, self::SOURCE_CHARGE_PLUS, self::SOURCE_ASTRA_OTOPOWER, self::SOURCE_STROOM, self::SOURCE_STARVO, self::SOURCE_MYPERTAMINA, self::SOURCE_MYWULING, self::SOURCE_PARKING_PLUS, self::SOURCE_CAZGO, self::SOURCE_RHECHARGE, self::SOURCE_MYHYUNDAI_ID, self::SOURCE_TOYOTA_ASTRA];

    /**
     * Operator default jalur generik per source bila operator staging kosong.
     * WAJIB: setiap source baru di whitelist spklu.provider_sources_generic
     * harus punya entri di sini — bila tidak, snapshot ber-operator kosong
     * akan auto-create Provider bernama slug source.
     */
    private const PROVIDER_SNAPSHOT_DEFAULT_OPERATOR = [
        self::SOURCE_HVT => 'HVT Charging',
        self::SOURCE_DAYAGREEN => 'Dayagreen',
        self::SOURCE_CHARGE_PLUS => 'Charge+',
        self::SOURCE_ASTRA_OTOPOWER => 'ASTRA OTOPOWER',
        self::SOURCE_STROOM => 'Stroom',
        self::SOURCE_STARVO => 'Starvo',
        self::SOURCE_MYPERTAMINA => 'Pertamina',
        self::SOURCE_MYWULING => 'Wuling',
        self::SOURCE_PARKING_PLUS => 'Parking+',
        self::SOURCE_CAZGO => 'Cazgo',
        self::SOURCE_RHECHARGE => 'RheCharge',
        self::SOURCE_MYHYUNDAI_ID => 'Hyundai',
        self::SOURCE_TOYOTA_ASTRA => 'Toyota Charging Stations',
    ];

    /** BPS kode_provinsi → nama provinsi (title case, konsisten dgn data historis). */
    public const PROVINCE_BY_BPS_CODE = [
        '11' => 'Aceh',
        '12' => 'Sumatera Utara',
        '13' => 'Sumatera Barat',
        '14' => 'Riau',
        '15' => 'Jambi',
        '16' => 'Sumatera Selatan',
        '17' => 'Bengkulu',
        '18' => 'Lampung',
        '19' => 'Bangka Belitung',
        '21' => 'Kepulauan Riau',
        '31' => 'DKI Jakarta',
        '32' => 'Jawa Barat',
        '33' => 'Jawa Tengah',
        '34' => 'DI Yogyakarta',
        '35' => 'Jawa Timur',
        '36' => 'Banten',
        '51' => 'Bali',
        '52' => 'Nusa Tenggara Barat',
        '53' => 'Nusa Tenggara Timur',
        '61' => 'Kalimantan Barat',
        '62' => 'Kalimantan Tengah',
        '63' => 'Kalimantan Selatan',
        '64' => 'Kalimantan Timur',
        '65' => 'Kalimantan Utara',
        '71' => 'Sulawesi Utara',
        '72' => 'Sulawesi Tengah',
        '73' => 'Sulawesi Selatan',
        '74' => 'Sulawesi Tenggara',
        '75' => 'Gorontalo',
        '76' => 'Sulawesi Barat',
        '81' => 'Maluku',
        '82' => 'Maluku Utara',
        '91' => 'Papua Barat',
        '92' => 'Papua',
    ];

    /** Label verbatim ESDM → tier kecepatan (semakin besar = semakin cepat). */
    private const TYPE_CHARGE_TIER = [
        'Slow Charging' => 1,
        'Medium Charging' => 2,
        'Fast Charging' => 3,
        'Ultra Fast Charging' => 4,
    ];

    /**
     * Label ESDM → label watt display (fallback; ESDM tidak menyediakan watt).
     * Kategori sesuai spesifikasi:
     *  - Slow/Medium Charging = AC, ≤22 kW
     *  - Fast Charging        = DC, 25–50 kW
     *  - Ultra Fast Charging  = DC, >50 kW (50kW, 60kW, 120kW, 150kW, 380kW, dst)
     */
    private const TYPE_CHARGE_WATT = [
        'Slow Charging' => '≤7 kW AC',
        'Medium Charging' => '≤22 kW AC',
        'Fast Charging' => '25–50 kW DC',
        'Ultra Fast Charging' => '>50 kW DC',
    ];

    /**
     * Nilai `is_active_charger` yang dianggap AKTIF. Sama dengan daftar yang
     * dipakai PlnChargerLocationController (API web & mobile PLN) — import CSV
     * menulis 'Y'/'N', tapi data lama bisa memakai varian lain.
     */
    private const ACTIVE_CHARGER_VALUES = ['Y', 'y', '1', 1, true, 'true', 'TRUE', 'aktif', 'Aktif', 'AKTIF'];

    /**
     * SubmissionStatusTypeID OCM >= 1000 = Delisted (1000 umum, 1001 duplikat,
     * 1002 decommissioned, dst). POI delisted tidak di-hydrate & stasiun
     * canonical-nya di-prune — baris openchargemap_pois tetap (audit raw).
     */
    private const OCM_DELISTED_MIN_STATUS_ID = 1000;

    /**
     * Label charging_type PLN (uppercase di charging_types) → label type_charge
     * canonical. "STANDARD CHARGING" dipetakan ke "Slow Charging" (bukan
     * "Standard") agar konsisten dgn konvensi label ESDM & filter mobile.
     */
    private const CHARGING_TYPE_TO_CANONICAL = [
        'FAST CHARGING' => 'Fast Charging',
        'MEDIUM CHARGING' => 'Medium Charging',
        'STANDARD CHARGING' => 'Slow Charging',
        'ULTRA FAST CHARGING' => 'Ultra Fast Charging',
    ];

    /**
     * Hydrate seluruh stasiun ESDM SPKLU ke charging_stations.
     *
     * Bila ada stasiun ESDM yang latitude/longitude-nya belum di-clean (masih
     * NULL padahal *_raw ada), otomatis jalankan geo cleaning dulu. Ini membuat
     * pipeline production-safe: urutan import → hydrate tetap menghasilkan
     * koordinat, tanpa harus ingat menjalankan esdm:clean-geo terpisah.
     *
     * Setelah charger box di-hydrate, fold status real-time per-box dari
     * connector_status yang sudah ada (bila poller pernah jalan). Charger box
     * yang konektornya belum terlacak tetap 'unknown' sampai poller berjalan.
     *
     * @return array{processed: int, created: int, updated: int, unchanged: int, skipped: int, chargers: int, geo_cleaned: int, charger_boxes_folded: int}
     */
    public function hydrateFromEsdm(): array
    {
        // Auto-clean geo bila ada stasiun yang belum di-normalize (production safety).
        $geoCleaned = 0;
        $needsGeoClean = EsdmSinggatSpkluStation::whereNull('latitude')
            ->whereNotNull('latitude_spklu_raw')
            ->exists();
        if ($needsGeoClean) {
            $cleaning = app(EsdmSinggatGeoCleaningService::class);
            $result = $cleaning->clean(false);
            $geoCleaned = $result['spklu']['fixed'] ?? 0;
        }

        $stations = EsdmSinggatSpkluStation::with(['installations.connectors'])->get();

        $statusMap = EsdmSinggatStationStatus::query()
            ->get()
            ->keyBy('station_esdm_id');

        $guesser = new ScrapeDedupService;
        $plnProvider = Provider::where('name', 'PLN Mobile')->first();

        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'chargers' => 0];

        DB::connection('ev')->transaction(function () use ($stations, $statusMap, $guesser, $plnProvider, &$stats) {
            foreach ($stations as $station) {
                $stats['processed']++;

                $data = $this->buildStationData($station, $statusMap, $guesser, $plnProvider);
                if ($data === null) {
                    $stats['skipped']++;

                    continue;
                }

                [$canonical, $masterChanged] = $this->upsertCanonicalStation(
                    self::SOURCE_ESDM,
                    $station->esdm_id,
                    $data
                );
                $stats[$canonical->wasRecentlyCreated
                    ? 'created'
                    : ($masterChanged ? 'updated' : 'unchanged')]++;

                [$chargersWritten, $chargersChanged] = $this->replaceChargersIfChanged($canonical, $station);
                $stats['chargers'] += $chargersWritten;

                if ($chargersChanged && ! $canonical->wasRecentlyCreated) {
                    $canonical->touch();
                }
            }
        });

        // Fold status real-time per-charger box dari connector_status yg sudah ada.
        // Backfill awal: semua charger box dapat status dari snapshot konektor terakhir.
        $chargerFolded = $this->foldAllChargerBoxesFromConnectorStatus();

        // Backfill status per-konektor (plug individual) dari snapshot terbaru.
        $connectorFolded = $this->foldAllConnectorsFromStatus();

        $stats['geo_cleaned'] = $geoCleaned;
        $stats['charger_boxes_folded'] = $chargerFolded;
        $stats['connectors_folded'] = $connectorFolded;

        return $stats;
    }

    /**
     * Hydrate seluruh stasiun PLN (pln_charger_locations) ke charging_stations.
     *
     * Satu lokasi PLN → satu stasiun canonical; satu detail charger aktif →
     * satu child charging_station_chargers (tanpa connectors — PLN tidak
     * melacak plug individual). Idempoten & re-runnable: upsert change-aware
     * by (source, source_station_id) — baris yang tidak berubah tidak
     * ditulis ulang (updated_at stabil), child charger disinkronkan by
     * source_charger_id.
     *
     * Setelah upsert, stasiun canonical source='pln' yang lokasinya sudah tidak
     * punya detail charger aktif (hilang dari CSV / semua non-aktif) di-prune
     * bersama link pln_esdm_station_matches yang menunjuknya.
     *
     * Data ESDM di tabel charging_stations TIDAK disentuh (source berbeda);
     * serving bisa dialihkan via config spklu.serving_source.
     *
     * @return array{processed: int, created: int, updated: int, unchanged: int, skipped: int, chargers: int, pruned: int}
     */
    public function hydrateFromPln(): array
    {
        $locations = PlnChargerLocation::with([
            'provider',
            'province',
            'plnChargerLocationDetails' => function ($query) {
                $query->whereIn('is_active_charger', self::ACTIVE_CHARGER_VALUES);
            },
            'plnChargerLocationDetails.chargerCategory',
            'plnChargerLocationDetails.merkCharger',
            'plnChargerLocationDetails.chargingType',
        ])
            ->whereHas('plnChargerLocationDetails', function ($query) {
                $query->whereIn('is_active_charger', self::ACTIVE_CHARGER_VALUES);
            })
            ->get();

        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'chargers' => 0, 'pruned' => 0];

        DB::connection('ev')->transaction(function () use ($locations, &$stats) {
            foreach ($locations as $location) {
                $stats['processed']++;

                $data = $this->buildPlnStationData($location);
                if ($data === null) {
                    $stats['skipped']++;

                    continue;
                }

                [$canonical, $masterChanged] = $this->upsertCanonicalStation(
                    self::SOURCE_PLN,
                    $location->id,
                    $data
                );
                $stats[$canonical->wasRecentlyCreated
                    ? 'created'
                    : ($masterChanged ? 'updated' : 'unchanged')]++;

                [$chargersWritten, $chargersChanged] = $this->syncPlnChargers($canonical, $location);
                $stats['chargers'] += $chargersWritten;

                // Perubahan nested charger adalah perubahan master — touch
                // stasiun induk supaya tertangkap delta sync klien.
                if ($chargersChanged && ! $canonical->wasRecentlyCreated) {
                    $canonical->touch();
                }
            }

            $stats['pruned'] = $this->pruneStalePlnStations($locations);
        });

        return $stats;
    }

    /**
     * Hydrate seluruh POI OpenChargeMap (openchargemap_pois) ke
     * charging_stations (source='ocm'). Pola sama dgn hydrateFromPln: upsert
     * change-aware by (source, source_station_id), child charger
     * replace-if-changed, stasiun stale (POI-nya hilang) di-prune.
     *
     * OCM tidak punya status real-time — availability dibiarkan 'unknown'.
     * POI delisted (SubmissionStatusTypeID >= 1000) dilewati & canonical-nya
     * di-prune. Row source='ocm' TIDAK di-serving di Indonesia
     * (spklu.serving_source tetap pln/esdm); tersimpan utk verifikasi
     * backend & negara lain nanti.
     *
     * @return array{processed: int, created: int, updated: int, unchanged: int, skipped: int, skipped_delisted: int, chargers: int, pruned: int}
     */
    public function hydrateFromOcm(): array
    {
        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'skipped_delisted' => 0, 'chargers' => 0, 'pruned' => 0];

        $activeOcmIds = [];

        // Chunked: worldwide ±272 ribu POI — satu transaksi per batch, bukan
        // satu transaksi raksasa / seluruh dataset di memori.
        OpenchargemapPoi::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->chunkById($this->ocmChunkSize, function ($pois) use (&$stats, &$activeOcmIds): void {
                DB::connection('ev')->transaction(function () use ($pois, &$stats, &$activeOcmIds): void {
                    foreach ($pois as $poi) {
                        $stats['processed']++;

                        // Delisted (decommissioned/duplikat/dst) → bukan stasiun
                        // aktif; tidak masuk $activeOcmIds sehingga canonical-nya
                        // ikut di-prune.
                        if ($this->isDelistedOcmPoi($poi)) {
                            $stats['skipped_delisted']++;

                            continue;
                        }

                        $data = $this->buildOcmStationData($poi);
                        if ($data === null) {
                            $stats['skipped']++;

                            continue;
                        }

                        [$canonical, $masterChanged] = $this->upsertCanonicalStation(
                            self::SOURCE_OCM,
                            $poi->ocm_id,
                            $data
                        );
                        $stats[$canonical->wasRecentlyCreated
                            ? 'created'
                            : ($masterChanged ? 'updated' : 'unchanged')]++;

                        [$chargersWritten, $chargersChanged] = $this->replaceOcmChargersIfChanged($canonical, $poi);
                        $stats['chargers'] += $chargersWritten;

                        if ($chargersChanged && ! $canonical->wasRecentlyCreated) {
                            $canonical->touch();
                        }

                        $activeOcmIds[] = $poi->ocm_id;
                    }
                });
            });

        $stats['pruned'] = $this->pruneStaleOcmStations($activeOcmIds);

        return $stats;
    }

    /**
     * Hapus stasiun canonical source='pln' yang lokasinya sudah tidak punya
     * detail charger aktif (hilang dari CSV / semua charger non-aktif), plus
     * link pln_esdm_station_matches yang menunjuk stasiun ter-prune.
     * Child chargers & connectors ikut terhapus via FK cascade.
     */
    private function pruneStalePlnStations($activeLocations): int
    {
        $activeLocationIds = $activeLocations->pluck('id')->all();

        $staleIds = ChargingStation::query()
            ->where('source', self::SOURCE_PLN)
            ->whereNotIn('source_station_id', $activeLocationIds)
            ->pluck('id')
            ->all();

        if ($staleIds === []) {
            return 0;
        }

        PlnEsdmStationMatch::whereIn('pln_station_id', $staleIds)->delete();

        return ChargingStation::query()
            ->whereIn('id', $staleIds)
            ->delete();
    }

    /**
     * Fold status untuk SEMUA konektor (plug) canonical dari esdm_singgat_connector_status.
     * Backfill awal saat hydrate. Poller berikutnya hanya fold delta.
     */
    private function foldAllConnectorsFromStatus(): int
    {
        $rows = DB::connection('ev')->table('esdm_singgat_connector_status')
            ->select(['connector_esdm_id', 'status_konektor', 'status', 'last_seen_at'])
            ->get();

        $folded = 0;
        foreach ($rows as $row) {
            ChargingStationConnector::query()
                ->where('source_connector_id', $row->connector_esdm_id)
                ->toBase() // mass update tanpa auto updated_at (status ≠ master).
                ->update([
                    'status_konektor' => $row->status_konektor,
                    'status' => $row->status,
                    'status_updated_at' => $row->last_seen_at,
                ]);
            $folded++;
        }

        return $folded;
    }

    /**
     * Fold status untuk SEMUA charger box canonical dari connector_status.
     * Dipanggil hydrate (bukan hanya poll delta) supaya initial backfill lengkap.
     */
    private function foldAllChargerBoxesFromConnectorStatus(): int
    {
        // Ambil semua installation_esdm_id unik dari connector_status
        $instIds = DB::connection('ev')->table('esdm_singgat_connector_status')
            ->whereNotNull('installation_esdm_id')
            ->distinct()
            ->pluck('installation_esdm_id')
            ->all();

        if (empty($instIds)) {
            return 0;
        }

        $instData = array_map(fn ($id) => ['installation_esdm_id' => $id], $instIds);

        return $this->foldEsdmChargerStatuses($instData);
    }

    /**
     * Fold status real-time agregat ESDM ke canonical (dipanggil poller setelah
     * meng-update esdm_singgat_station_status). Update no-op bila stasiun belum
     * di-hydrate.
     *
     * @param  array{availability_level: string, available_count: int, charging_count: int, finishing_count: int, aggregated_at?: Carbon|null}  $aggregate
     */
    public function foldEsdmStatus(int $stationEsdmId, array $aggregate): void
    {
        ChargingStation::query()
            ->where('source', self::SOURCE_ESDM)
            ->where('source_station_id', $stationEsdmId)
            ->toBase() // mass update tanpa auto updated_at (status ≠ master).
            ->update([
                'availability_level' => $aggregate['availability_level'],
                'available_count' => $aggregate['available_count'],
                'charging_count' => $aggregate['charging_count'],
                'finishing_count' => $aggregate['finishing_count'],
                'status_updated_at' => $aggregate['aggregated_at'] ?? now(),
            ]);
    }

    /**
     * Fold status real-time per charger box (instalasi) ESDM ke canonical.
     *
     * Dipanggil poller setelah update konektor status. Untuk setiap charger box
     * canonical yang punya source_charger_id (ESDM instalasi id), hitung agregat
     * dari konektor-konektornya: berapa available/charging/finishing, lalu
     * turunkan availability_level. No-op bila charger box belum di-hydrate.
     *
     * @param  array<int, array{installation_esdm_id: int, aggregated_at?: Carbon|null}>  $installations  list of installation esdm IDs touched by this poll
     */
    public function foldEsdmChargerStatuses(array $installations, $aggregatedAt = null): int
    {
        $ids = array_column($installations, 'installation_esdm_id');
        $ids = array_values(array_filter($ids));
        if (empty($ids)) {
            return 0;
        }

        // Agregat status per instalasi dari esdm_singgat_connector_status.
        // Join via installation_esdm_id di connector_status.
        $rows = DB::connection('ev')->table('esdm_singgat_connector_status')
            ->selectRaw('
                installation_esdm_id,
                count(*) as total,
                sum(status_konektor = "available") as avail,
                sum(status_konektor = "charging") as charg,
                sum(status_konektor = "finishing") as finish
            ')
            ->whereIn('installation_esdm_id', $ids)
            ->groupBy('installation_esdm_id')
            ->get();

        $folded = 0;
        $ts = $aggregatedAt ?? now();
        foreach ($rows as $row) {
            $avail = (int) $row->avail;
            $charg = (int) $row->charg;
            $finish = (int) $row->finish;
            $total = (int) $row->total;
            $level = $this->computeAvailabilityLevel($avail, $finish, $charg, $total);

            ChargingStationCharger::query()
                ->where('source_charger_id', $row->installation_esdm_id)
                ->toBase() // mass update tanpa auto updated_at (status ≠ master).
                ->update([
                    'availability_level' => $level,
                    'available_count' => $avail,
                    'charging_count' => $charg,
                    'finishing_count' => $finish,
                    'status_updated_at' => $ts,
                ]);
            $folded++;
        }

        return $folded;
    }

    /**
     * availability_level dari count. Dipakai untuk station & charger box.
     *
     * Logika sederhana: ada slot bebas → hijau (available). Tidak ada → merah
     * (occupied), apapun status konektornya (charging/finishing). finishing_count
     * tetap disimpan utk info detail "segera bebas" tapi tidak mengubah warna.
     */
    private function computeAvailabilityLevel(int $avail, int $finish, int $charg, int $total): string
    {
        if ($total === 0) {
            return 'offline';
        }
        if ($avail > 0) {
            return 'available';
        }

        // Tidak ada slot bebas. Bedakan occupied (semua sibuk) vs offline (mati).
        $activeCount = $avail + $finish + $charg;
        if ($activeCount > 0) {
            return 'occupied';
        }

        return 'offline';
    }

    /**
     * Atribut availabilitas — ditulis TANPA menaikkan updated_at (status
     * real-time tidak boleh memicu delta sync klien).
     */
    private const AVAILABILITY_KEYS = [
        'availability_level',
        'available_count',
        'charging_count',
        'finishing_count',
        'status_updated_at',
    ];

    /** Perbandingan longgar nilai lama vs baru (float utk numerik, == utk array). */
    private function looseDifferent(mixed $current, mixed $new): bool
    {
        if (is_numeric($current) && is_numeric($new)) {
            return (float) $current !== (float) $new;
        }
        if (is_array($current) || is_array($new)) {
            return $current != $new;
        }

        return (string) $current !== (string) $new;
    }

    /**
     * Upsert stasiun kanonik change-aware: hanya menulis bila ada perubahan
     * atribut master; atribut availabilitas ditulis tanpa timestamps.
     *
     * @return array{0: ChargingStation, 1: bool} [station, masterChanged]
     */
    private function upsertCanonicalStation(string $source, int|string $sourceStationId, array $data): array
    {
        $station = ChargingStation::query()
            ->where('source', $source)
            ->where('source_station_id', $sourceStationId)
            ->first();

        if ($station === null) {
            return [
                ChargingStation::create(array_merge($data, [
                    'source' => $source,
                    'source_station_id' => $sourceStationId,
                ])),
                true,
            ];
        }

        $masterChanged = false;
        $availabilityDirty = false;

        foreach ($data as $key => $value) {
            if (in_array($key, self::AVAILABILITY_KEYS, true)) {
                if ($this->looseDifferent($station->{$key}, $value)) {
                    $availabilityDirty = true;
                    $station->{$key} = $value;
                }
                continue;
            }
            if ($this->looseDifferent($station->{$key}, $value)) {
                $masterChanged = true;
                $station->{$key} = $value;
            }
        }

        if ($masterChanged) {
            $station->save(); // updated_at ter-bump — memang perubahan master.
        } elseif ($availabilityDirty) {
            $station->timestamps = false;
            $station->save(); // status saja — jangan sentuh updated_at.
            $station->timestamps = true;
        }

        return [$station, $masterChanged];
    }

    // ─── Roll-up master data ────────────────────────────────────────────────

    /**
     * Bangun data kanonik untuk satu stasiun ESDM. Return null bila stasiun
     * tidak layak di-serving (mis. tanpa instalasi / tanpa nama).
     */
    private function buildStationData(
        EsdmSinggatSpkluStation $station,
        $statusMap,
        ScrapeDedupService $guesser,
        ?Provider $plnProvider
    ): ?array {
        $namaLokasi = trim((string) $station->nama_stasiun);
        if ($namaLokasi === '') {
            return null;
        }

        $installations = $station->installations;
        $primaryType = $this->resolvePrimaryTypeCharge($installations->pluck('jenis_pengisian_spklu')->all());
        $totalKonektor = (int) $installations->reduce(
            fn ($carry, $inst) => $carry + (int) $inst->connectors->count(),
            0
        );
        if ($totalKonektor === 0) {
            $totalKonektor = (int) $station->count_konektor;
        }

        [$providerId, $providerName] = $this->resolveProvider(
            $station->nama_badan_usaha, $guesser, $plnProvider, $namaLokasi
        );

        $raw = $station->raw_payload;
        $status = $statusMap[$station->esdm_id] ?? null;

        // Koordinat terbaik: manual_fixed > verified > drift_minor (OSM candidate)
        // > cleaned > raw. drift_major / not_found / province_mismatch tidak
        // dipakai karena butuh review manual — fallback ke koordinat cleaned.
        $best = app(GeoVerificationService::class)->getBestCoordinate($station);

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $station->alamat_spklu,
            'latitude' => $best['latitude'],
            'longitude' => $best['longitude'],
            'kode_provinsi' => $station->kode_provinsi,
            'provinsi' => self::PROVINCE_BY_BPS_CODE[(string) $station->kode_provinsi] ?? null,
            'kabupaten_kota' => null, // ESDM hanya menyediakan kode_kota, bukan nama
            'kategori_tol' => $raw['kategori_tol'] ?? ($this->resolveTollCategory($raw['kategori_tol'] ?? null, $namaLokasi, $station->alamat_spklu) === 'TOLL' ? 'TOL' : 'NON TOL'),
            'kategori_lokasi' => $raw['location_category'] ?? $raw['kategori_lokasi'] ?? null,
            'toll_category' => $this->resolveTollCategory($raw['kategori_tol'] ?? null, $namaLokasi, $station->alamat_spklu),
            'location_category' => $this->resolveLocationCategory($raw['location_category'] ?? $raw['kategori_lokasi'] ?? null, $namaLokasi, $station->alamat_spklu),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => $installations->count(),
            'total_konektor' => $totalKonektor,
            'nama_badan_usaha' => $station->nama_badan_usaha,
            'provider_id' => $providerId,
            'provider_name' => $providerName,
            'harga_pengisian' => $this->joinDistinctRaw($installations->pluck('harga_pengisian_raw')->all()),
            'harga_layanan' => $this->joinDistinctRaw($installations->pluck('harga_layanan_raw')->all()),
            'estimasi' => $station->estimasi,
            'estimasi_menit' => $station->estimasi_menit,
            'jarak' => isset($raw['jarak']) ? (float) $raw['jarak'] : null,
            'availability_level' => $status?->availability_level ?? 'unknown',
            'available_count' => $status?->available_count ?? 0,
            'charging_count' => $status?->charging_count ?? 0,
            'finishing_count' => $status?->finishing_count ?? 0,
            'status_updated_at' => $status?->aggregated_at,
            'raw_payload' => $raw,
        ];
    }

    /**
     * Bangun snapshot desired charger+connector ESDM (tanpa menulis DB).
     *
     * @return array<int, array{charger: array<string, mixed>, connectors: list<array<string, mixed>>}>
     */
    private function buildDesiredEsdmChargers(EsdmSinggatSpkluStation $station): array
    {
        $desired = [];
        foreach ($station->installations as $inst) {
            $connectors = $inst->connectors;
            $firstConnector = $connectors->first();

            $desired[] = [
                'charger' => [
                    'source_charger_id' => $inst->esdm_id,
                    'chargerbox_id' => $inst->nomor_identitas,
                    'type_charge' => $inst->jenis_pengisian_spklu,
                    'nama' => $inst->merek_mesin,
                    'watt' => isset(self::TYPE_CHARGE_WATT[$inst->jenis_pengisian_spklu])
                        ? self::TYPE_CHARGE_WATT[$inst->jenis_pengisian_spklu]
                        : null,
                    'jumlah_charger' => 1,
                    'jumlah_konektor' => $connectors->count(),
                    'icon' => null,
                    'gambar' => $firstConnector?->img_path,
                    'harga_pengisian' => $inst->harga_pengisian_raw,
                    'harga_layanan' => $inst->harga_layanan_raw,
                ],
                'connectors' => $connectors->map(fn ($kon) => [
                    'source_connector_id' => $kon->esdm_id,
                    'nama_konektor' => $kon->nama_konektor,
                    'img_path' => $kon->img_path,
                ])->all(),
            ];
        }

        return $desired;
    }

    /** Snapshot existing charger+connector utk perbandingan (dipakai semua source). */
    private function buildExistingChargerSnapshot(ChargingStation $canonical): array
    {
        return $canonical->chargers()->with('connectors')->get()->map(fn ($charger) => [
            'charger' => [
                'source_charger_id' => $charger->source_charger_id,
                'chargerbox_id' => $charger->chargerbox_id,
                'type_charge' => $charger->type_charge,
                'nama' => $charger->nama,
                'watt' => $charger->watt,
                'jumlah_charger' => $charger->jumlah_charger,
                'jumlah_konektor' => $charger->jumlah_konektor,
                'icon' => $charger->icon,
                'gambar' => $charger->gambar,
                'harga_pengisian' => $charger->harga_pengisian,
                'harga_layanan' => $charger->harga_layanan,
                'tarif' => $charger->tarif,
            ],
            'connectors' => $charger->connectors->map(fn ($kon) => [
                'source_connector_id' => $kon->source_connector_id,
                'nama_konektor' => $kon->nama_konektor,
                'img_path' => $kon->img_path,
            ])->all(),
        ])->all();
    }

    /**
     * Replace child charger+konektor ESDM HANYA bila berbeda — mengembalikan
     * [jumlahCharger, berubah]. Identik → nol penulisan (idempoten).
     *
     * @return array{0: int, 1: bool}
     */
    private function replaceChargersIfChanged(ChargingStation $canonical, EsdmSinggatSpkluStation $station): array
    {
        $desired = $this->buildDesiredEsdmChargers($station);

        if ($this->buildExistingChargerSnapshot($canonical) == $desired) {
            return [count($desired), false];
        }

        $canonical->chargers()->delete();

        $inserted = 0;
        foreach ($desired as $row) {
            $charger = ChargingStationCharger::create(
                array_merge($row['charger'], ['station_id' => $canonical->id])
            );
            foreach ($row['connectors'] as $conn) {
                ChargingStationConnector::create(
                    array_merge($conn, ['charger_id' => $charger->id])
                );
            }
            $inserted++;
        }

        return [$inserted, true];
    }

    // ─── PLN (pln_charger_locations) ────────────────────────────────────────

    /**
     * Bangun data kanonik untuk satu lokasi PLN. Return null bila tidak layak
     * di-serving (mis. tanpa nama).
     */
    private function buildPlnStationData(PlnChargerLocation $location): ?array
    {
        $namaLokasi = trim((string) $location->name);
        if ($namaLokasi === '') {
            return null;
        }

        $details = $location->plnChargerLocationDetails;

        $types = $details->map(fn ($detail) => $this->canonicalChargingType($detail))
            ->filter()
            ->values()
            ->all();
        $primaryType = $this->resolvePrimaryTypeCharge($types);

        $totalKonektor = (int) $details->reduce(
            fn ($carry, $detail) => $carry + (int) $detail->count_connector_charger,
            0
        );

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $location->address,
            'latitude' => $location->latitude,
            'longitude' => $location->longitude,
            'kode_provinsi' => null, // PLN memakai FK province_id, bukan kode BPS
            'provinsi' => $location->province?->name,
            'kabupaten_kota' => null, // PLN tidak menyediakan kabupaten/kota
            'kategori_tol' => $location->kategori_tol,
            'kategori_lokasi' => $location->locationCategory?->name,
            'toll_category' => $this->resolveTollCategory($location->kategori_tol, $namaLokasi, $location->address),
            'location_category' => $this->resolveLocationCategory($location->locationCategory?->name, $namaLokasi, $location->address),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => $details->count(),
            'total_konektor' => $totalKonektor,
            'provider_id' => $location->provider_id,
            'provider_name' => $location->provider?->name,
            'availability_level' => 'unknown',
            'available_count' => 0,
            'charging_count' => 0,
            'finishing_count' => 0,
            'status_updated_at' => null,
            'raw_payload' => $this->buildPlnRawPayload($location),
        ];
    }

    /**
     * Sinkronkan child charger stasiun PLN secara change-aware: bandingkan
     * baris desired vs existing by source_charger_id; hapus yang hilang,
     * update yang berubah, insert yang baru.
     *
     * @return array{0: int, 1: bool} [jumlahCharger, berubah]
     */
    private function syncPlnChargers(ChargingStation $canonical, PlnChargerLocation $location): array
    {
        $desired = [];
        foreach ($location->plnChargerLocationDetails as $detail) {
            $typeCharge = $this->canonicalChargingType($detail);
            $desired[$detail->id] = [
                'source_charger_id' => $detail->id,
                'chargerbox_id' => $detail->chargebox_id,
                'type_charge' => $typeCharge,
                'nama' => $detail->merkCharger?->name ?? $detail->chargebox_name,
                'watt' => $typeCharge !== null ? (self::TYPE_CHARGE_WATT[$typeCharge] ?? null) : null,
                'jumlah_charger' => 1,
                'jumlah_konektor' => (int) $detail->count_connector_charger,
                'icon' => null,
                'gambar' => null,
            ];
        }

        $existing = $canonical->chargers()->get()->keyBy('source_charger_id');
        $changed = false;

        $deleted = $canonical->chargers()
            ->whereNotIn('source_charger_id', array_keys($desired))
            ->delete();
        if ($deleted > 0) {
            $changed = true;
        }

        $written = 0;
        foreach ($desired as $sourceId => $row) {
            $current = $existing->get($sourceId);
            if ($current === null) {
                ChargingStationCharger::create(array_merge($row, ['station_id' => $canonical->id]));
                $changed = true;
                $written++;
                continue;
            }
            $dirty = false;
            foreach ($row as $key => $value) {
                if ($this->looseDifferent($current->{$key}, $value)) {
                    $current->{$key} = $value;
                    $dirty = true;
                }
            }
            if ($dirty) {
                $current->save();
                $changed = true;
            }
            $written++;
        }

        return [$written, $changed];
    }

    /**
     * Map label charging_type PLN (uppercase) ke label type_charge canonical.
     * Daya chargebox (kw) diutamakan — kategori PLN tidak konsisten (7 kW bisa
     * berlabel ULTRA FAST, 100 kW bisa berlabel MEDIUM/STANDARD). Fallback ke
     * label hanya bila daya tidak tersedia/tidak valid.
     */
    private function canonicalChargingType(PlnChargerLocationDetail $detail): ?string
    {
        $fromPower = $this->deriveCanonicalTypeFromPower($detail->power);
        if ($fromPower !== null) {
            return $fromPower;
        }

        $name = strtoupper(trim((string) $detail->chargingType?->name));
        if ($name === '') {
            return null;
        }

        return self::CHARGING_TYPE_TO_CANONICAL[$name] ?? null;
    }

    /**
     * Derive tier kecepatan dari daya chargebox (kW):
     * ≤11 kW → Slow, ≤22 → Medium, ≤50 → Fast, >50 → Ultra Fast.
     * Nilai non-numerik / ≤0 dianggap tidak valid → null (fallback ke label).
     */
    private function deriveCanonicalTypeFromPower(mixed $power): ?string
    {
        $kw = is_numeric($power) ? (float) $power : null;

        if ($kw === null || $kw <= 0) {
            return null;
        }

        if ($kw <= 11) {
            return 'Slow Charging';
        }
        if ($kw <= 22) {
            return 'Medium Charging';
        }
        if ($kw <= 50) {
            return 'Fast Charging';
        }

        return 'Ultra Fast Charging';
    }

    /** Snapshot raw data PLN (audit) — termasuk power numerik aktual per charger. */
    private function buildPlnRawPayload(PlnChargerLocation $location): array
    {
        return [
            'pln_charger_location_id' => $location->id,
            'name' => $location->name,
            'address' => $location->address,
            'provider_id' => $location->provider_id,
            'provider_name' => $location->provider?->name,
            'province_name' => $location->province?->name,
            'owner_machine' => $location->owner_machine,
            'kategori_tol' => $location->kategori_tol,
            'details' => $location->plnChargerLocationDetails->map(fn ($detail) => [
                'chargebox_id' => $detail->chargebox_id,
                'chargebox_name' => $detail->chargebox_name,
                'power' => $detail->power,
                'is_active_charger' => $detail->is_active_charger,
                'count_connector_charger' => $detail->count_connector_charger,
                'operation_date' => $detail->operation_date,
                'year' => $detail->year,
                'charging_type' => $detail->chargingType?->name,
                'charger_category' => $detail->chargerCategory?->name,
                'merk_charger' => $detail->merkCharger?->name,
            ])->all(),
        ];
    }

    // ─── OCM (openchargemap_pois) ───────────────────────────────────────────

    /**
     * Apakah POI berstatus delisted OCM (SubmissionStatusTypeID >= 1000)?
     * Menerima bentuk compact (SubmissionStatusTypeID int) maupun verbose
     * (SubmissionStatus.ID). OCM tidak menghapus POI — penonaktifan ditandai
     * lewat status ini, maka propagasi penghapusan bergantung filter ini.
     */
    private function isDelistedOcmPoi(OpenchargemapPoi $poi): bool
    {
        $raw = $poi->raw_payload ?? [];
        $statusId = (int) (data_get($raw, 'SubmissionStatusTypeID')
            ?? data_get($raw, 'SubmissionStatus.ID')
            ?? 0);

        return $statusId >= self::OCM_DELISTED_MIN_STATUS_ID;
    }

    /**
     * Bangun data kanonik untuk satu POI OCM. Return null bila tidak layak
     * (nama & koordinat kosong — koordinat sudah di-filter di query).
     */
    private function buildOcmStationData(OpenchargemapPoi $poi): ?array
    {
        $namaLokasi = trim((string) $poi->title);
        if ($namaLokasi === '') {
            $namaLokasi = 'OCM POI '.$poi->ocm_id;
        }

        $connectionRows = $this->ocmConnectionRows($poi->connections);
        $primaryType = $this->resolvePrimaryTypeCharge(
            array_map(fn ($row) => $row['type_charge'], $connectionRows)
        );

        $totalKonektor = (int) array_sum(array_map(fn ($row) => $row['jumlah'], $connectionRows));
        if ($totalKonektor === 0 && $poi->number_of_points !== null) {
            $totalKonektor = (int) $poi->number_of_points;
        }

        $alamat = implode(', ', array_filter([
            trim((string) $poi->address_line1),
            trim((string) $poi->address_line2),
        ])) ?: null;

        [$providerId, $providerName] = $this->resolveOcmProvider($poi);

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $alamat,
            'latitude' => $poi->latitude,
            'longitude' => $poi->longitude,
            'kode_provinsi' => null, // OCM tidak menyediakan kode BPS
            'provinsi' => $this->normalizeOcmRegion($poi->state_or_province),
            'kabupaten_kota' => $this->normalizeOcmRegion($poi->town),
            'kategori_tol' => null,
            'kategori_lokasi' => null,
            'toll_category' => $this->resolveTollCategory(null, $namaLokasi, $alamat),
            'location_category' => $this->resolveLocationCategory(null, $namaLokasi, $alamat),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => count($connectionRows),
            'total_konektor' => $totalKonektor,
            'nama_badan_usaha' => $poi->operator,
            'provider_id' => $providerId,
            'provider_name' => $providerName,
            'harga_pengisian' => $poi->usage_cost, // teks bebas OCM (mis. "IDR 2467/kWh")
            'harga_layanan' => null,
            'availability_level' => 'unknown', // OCM tanpa realtime
            'available_count' => 0,
            'charging_count' => 0,
            'finishing_count' => 0,
            'status_updated_at' => null,
            // Legacy import file (data ID lama) tidak menyimpan negara —
            // seluruhnya Indonesia.
            'country_code' => $poi->country_code ?: 'ID',
            'raw_payload' => $poi->raw_payload ?? ['ocm_id' => $poi->ocm_id],
        ];
    }

    /**
     * Normalisasi entri Connections OCM — menerima TIGA bentuk yang tersimpan
     * di openchargemap_pois.connections: raw verbose (ConnectionType.Title /
     * PowerKW / Quantity), raw compact hasil ocm:sync (ConnectionTypeID /
     * LevelID / CurrentTypeID int — nama dari katalog referencedata), dan
     * bentuk normalisasi tools Python (nama / daya_kw / jumlah — hasil
     * ocm:import dari file JSON).
     *
     * @return list<array{nama: string|null, daya_kw: float|null, arus: string|null, level: string|null, jumlah: int, type_charge: string|null}>
     */
    private function ocmConnectionRows(?array $connections): array
    {
        $reference = app(OcmReferenceDataService::class);
        $rows = [];

        foreach ((array) $connections as $connection) {
            if (! is_array($connection)) {
                continue;
            }

            $dayaKw = $connection['daya_kw'] ?? $connection['PowerKW'] ?? null;
            $dayaKw = is_numeric($dayaKw) ? (float) $dayaKw : null;

            $typeId = (int) ($connection['ConnectionTypeID'] ?? data_get($connection, 'ConnectionType.ID') ?? 0);
            $currentTypeId = (int) ($connection['CurrentTypeID'] ?? data_get($connection, 'CurrentType.ID') ?? 0);
            $levelTitle = $connection['level']
                ?? data_get($connection, 'Level.Title')
                ?? (($levelId = (int) ($connection['LevelID'] ?? 0)) > 0 ? $reference->levelTitle($levelId) : null);

            $rows[] = [
                'nama' => $connection['nama']
                    ?? data_get($connection, 'ConnectionType.Title')
                    ?? ($typeId > 0 ? $reference->connectionTypeTitle($typeId) : null),
                'daya_kw' => $dayaKw,
                'arus' => $connection['arus']
                    ?? data_get($connection, 'CurrentType.Title')
                    ?? ($currentTypeId > 0 ? $reference->currentTypeTitle($currentTypeId) : null),
                'level' => $levelTitle,
                'jumlah' => max(0, (int) ($connection['jumlah'] ?? $connection['Quantity'] ?? 1)),
                'type_charge' => $this->ocmConnectionType($dayaKw, $levelTitle),
            ];
        }

        return $rows;
    }

    /**
     * Tier kecepatan satu koneksi OCM. Daya (PowerKW) diutamakan lewat
     * deriveCanonicalTypeFromPower (aturan sama dgn charger PLN); fallback ke
     * judul Level OCM bila daya tidak tersedia.
     */
    private function ocmConnectionType(?float $dayaKw, ?string $levelTitle): ?string
    {
        $fromPower = $this->deriveCanonicalTypeFromPower($dayaKw);
        if ($fromPower !== null) {
            return $fromPower;
        }

        $level = strtolower(trim((string) $levelTitle));

        return match (true) {
            str_contains($level, 'level 1') => 'Slow Charging',
            str_contains($level, 'level 2') => 'Medium Charging',
            str_contains($level, 'level 3') => 'Fast Charging',
            default => null,
        };
    }

    /** Title-case nama wilayah OCM ("DKI JAKARTA" → "Dki Jakarta"). */
    private function normalizeOcmRegion(?string $region): ?string
    {
        $region = trim((string) $region);

        return $region === '' ? null : ucwords(strtolower($region));
    }

    /**
     * Resolve provider utk POI OCM lewat ocm_operator_matches: by
     * OperatorInfo.ID dulu (paling spesifik), fallback by-title utk POI jalur
     * import file lama yang tanpa OperatorInfo. Hanya match status
     * auto/manual yang dipakai — pending menunggu review admin.
     * Tanpa match → provider_name string mentah, provider_id null.
     *
     * @return array{0: string|null, 1: string|null} [provider_id, provider_name]
     */
    private function resolveOcmProvider(OpenchargemapPoi $poi): array
    {
        $raw = $poi->raw_payload ?? [];
        $reference = app(OcmReferenceDataService::class);

        // Bentuk verbose (OperatorInfo.ID) maupun compact (OperatorID int)
        // sama-sama diterima; judul fallback dari katalog referencedata.
        $operatorId = (int) (data_get($raw, 'OperatorInfo.ID')
            ?? data_get($raw, 'OperatorID')
            ?? 0);
        $title = trim((string) (data_get($raw, 'OperatorInfo.Title')
            ?? ($operatorId > 0 ? $reference->operatorTitle($operatorId) : null)
            ?? $poi->operator
            ?? ''));

        $match = OcmOperatorMatch::query()
            ->whereIn('match_status', ['auto', 'manual'])
            ->when($operatorId > 0, function ($query) use ($operatorId, $title) {
                $query->where(function ($sub) use ($operatorId, $title) {
                    $sub->where('ocm_operator_id', $operatorId);
                    if ($title !== '') {
                        $sub->orWhereRaw('LOWER(operator_title) = ?', [strtolower($title)]);
                    }
                });
            }, function ($query) use ($title) {
                if ($title !== '') {
                    $query->whereRaw('LOWER(operator_title) = ?', [strtolower($title)]);
                }
            })
            // ID match lebih spesifik daripada title match.
            ->orderByDesc('ocm_operator_id')
            ->first();

        if ($match !== null && $match->provider_id !== null) {
            return [$match->provider_id, $match->provider?->name];
        }

        return $title === '' ? [null, null] : [null, $title];
    }

    /**
     * Bangun snapshot desired charger OCM — satu charger per tipe koneksi
     * (CCS2, CHAdeMO, ...) dgn jumlah konektor dari Quantity.
     *
     * @return array<int, array{charger: array<string, mixed>, connectors: list<array<string, mixed>>}>
     */
    private function buildDesiredOcmChargers(OpenchargemapPoi $poi): array
    {
        $desired = [];
        foreach ($this->ocmConnectionRows($poi->connections) as $row) {
            $desired[] = [
                'charger' => [
                    'source_charger_id' => null,
                    'chargerbox_id' => null,
                    'type_charge' => $row['type_charge'],
                    'nama' => $row['nama'],
                    // Daya aktual OCM lebih akurat daripada label tier.
                    'watt' => $row['daya_kw'] !== null
                        ? rtrim(rtrim(number_format($row['daya_kw'], 1, '.', ''), '0'), '.').' kW'
                        : ($row['type_charge'] !== null ? (self::TYPE_CHARGE_WATT[$row['type_charge']] ?? null) : null),
                    'jumlah_charger' => 1,
                    'jumlah_konektor' => $row['jumlah'] > 0 ? $row['jumlah'] : 1,
                    'icon' => null,
                    'gambar' => null,
                    'harga_pengisian' => null,
                    'harga_layanan' => null,
                ],
                'connectors' => [], // plug individual tidak dilacak OCM
            ];
        }

        return $desired;
    }

    /**
     * Replace child charger OCM HANYA bila berbeda — pola replaceChargersIfChanged
     * ESDM. Identik → nol penulisan (idempoten).
     *
     * @return array{0: int, 1: bool}
     */
    private function replaceOcmChargersIfChanged(ChargingStation $canonical, OpenchargemapPoi $poi): array
    {
        $desired = $this->buildDesiredOcmChargers($poi);

        if ($this->buildExistingChargerSnapshot($canonical) == $desired) {
            return [count($desired), false];
        }

        $canonical->chargers()->delete();

        foreach ($desired as $row) {
            ChargingStationCharger::create(
                array_merge($row['charger'], ['station_id' => $canonical->id])
            );
        }

        return [count($desired), true];
    }

    /**
     * Hapus stasiun canonical source='ocm' yang POI-nya sudah tidak ada di
     * openchargemap_pois (terhapus oleh ocm:import --replace / sync).
     * Child chargers ikut terhapus via FK cascade.
     */
    private function pruneStaleOcmStations(array $activeOcmIds): int
    {
        return ChargingStation::query()
            ->where('source', self::SOURCE_OCM)
            ->when($activeOcmIds !== [], fn ($query) => $query->whereNotIn('source_station_id', $activeOcmIds))
            ->delete();
    }

    /**
     * Hydrate titik Buzz ID (buzz_id_points) ke charging_stations
     * (source='buzz_id'). Pola sama dgn hydrateFromEchargeIntl.
     *
     * @return array{processed: int, created: int, updated: int, unchanged: int, skipped: int, chargers: int, pruned: int}
     */
    public function hydrateFromBuzzId(): array
    {
        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'chargers' => 0, 'pruned' => 0];
        $activeBuzzIds = [];

        $points = BuzzIdPoint::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('id')
            ->get();

        DB::connection('ev')->transaction(function () use ($points, &$stats, &$activeBuzzIds): void {
            foreach ($points as $point) {
                $stats['processed']++;

                $data = $this->buildBuzzIdStationData($point);
                if ($data === null) {
                    $stats['skipped']++;

                    continue;
                }

                [$canonical, $masterChanged] = $this->upsertCanonicalStation(
                    self::SOURCE_BUZZ_ID,
                    $point->external_id,
                    $data
                );
                $stats[$canonical->wasRecentlyCreated
                    ? 'created'
                    : ($masterChanged ? 'updated' : 'unchanged')]++;

                [$chargersWritten, $chargersChanged] = $this->replaceBuzzChargersIfChanged($canonical, $point);
                if ($chargersChanged) {
                    $stats['chargers'] += $chargersWritten;
                }

                if ($chargersChanged && ! $canonical->wasRecentlyCreated) {
                    $canonical->touch();
                }

                $activeBuzzIds[] = $point->external_id;
            }
        });

        if ($points->isNotEmpty() && $activeBuzzIds === []) {
            // Semua titik snapshot ada tapi SEMUA di-skip → tanpa titik aktif.
            // Prune di-skip agar snapshot tidak layak tidak menghapus SEMUA station source ini.
            $stats['pruned'] = 0;
        } else {
            $stats['pruned'] = ChargingStation::query()
                ->where('source', self::SOURCE_BUZZ_ID)
                ->when($activeBuzzIds !== [], fn ($q) => $q->whereNotIn('source_station_id', $activeBuzzIds))
                ->delete();
        }

        return $stats;
    }

    // ─── Voltron (voltron_points) ───────────────────────────────────────────

    /**
     * Hydrate stasiun Voltron (voltron_points) ke charging_stations
     * (source='voltron'). Pola sama dgn hydrateFromOcm: upsert change-aware
     * by (source, source_station_id), child charger replace-if-changed,
     * stasiun stale (titik hilang dari adaptor) di-prune.
     *
     * Bedanya dgn OCM: Voltron punya status snapshot per konektor —
     * availability diisi dari counts (Available/Charging), ditulis TANPA
     * menaikkan updated_at (upsertCanonicalStation menangani itu).
     *
     * @return array{processed: int, created: int, updated: int, unchanged: int, skipped: int, chargers: int, pruned: int}
     */
    public function hydrateFromVoltron(): array
    {
        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'chargers' => 0, 'pruned' => 0];
        $activeVoltronIds = [];

        $points = VoltronPoint::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('id')
            ->get();

        DB::connection('ev')->transaction(function () use ($points, &$stats, &$activeVoltronIds): void {
            foreach ($points as $point) {
                $stats['processed']++;

                $data = $this->buildVoltronStationData($point);
                if ($data === null) {
                    $stats['skipped']++;

                    continue;
                }

                [$canonical, $masterChanged] = $this->upsertCanonicalStation(
                    self::SOURCE_VOLTRON,
                    $point->external_id,
                    $data
                );
                $stats[$canonical->wasRecentlyCreated
                    ? 'created'
                    : ($masterChanged ? 'updated' : 'unchanged')]++;

                [$chargersWritten, $chargersChanged] = $this->replaceVoltronChargersIfChanged($canonical, $point);
                if ($chargersChanged) {
                    $stats['chargers'] += $chargersWritten;
                }

                if ($chargersChanged && ! $canonical->wasRecentlyCreated) {
                    $canonical->touch();
                }

                $activeVoltronIds[] = $point->external_id;
            }
        });

        if ($points->isNotEmpty() && $activeVoltronIds === []) {
            // Semua titik snapshot ada tapi SEMUA di-skip (tidak layak
            // hydrate) → tanpa titik aktif. Prune di-skip agar snapshot
            // yang tidak layak tidak menghapus SEMUA station source ini.
            $stats['pruned'] = 0;
        } else {
            $stats['pruned'] = ChargingStation::query()
                ->where('source', self::SOURCE_VOLTRON)
                ->when($activeVoltronIds !== [], fn ($q) => $q->whereNotIn('source_station_id', $activeVoltronIds))
                ->delete();
        }

        return $stats;
    }

    /**
     * Hydrate SEMUA titik pln_splu valid (koordinat ada) — REVISI 2026-12-01:
     * kurasi dilakukan PER PROVIDER di lapisan serving (gate
     * operator_data_disetujui, lihat SpkluServing::applyComposition), bukan
     * per titik. `status_persetujuan` tidak lagi menjadi syarat hydration —
     * kolom tetap ada di staging sebagai jejak kurasi lama. REVISI 2026-12-01
     * (Task B, approval-gated): hydration TIDAK auto-create Provider —
     * provider baru hanya lahir lewat operator-approve (satu pintu);
     * titik providernya belum ada → provider_id null, provider_name tetap
     * string operator (gate serving match di nama). Operator efektif
     * di-mapping alias → nama resmi sebelum resolusi provider.
     *
     * @return array{processed: int, created: int, updated: int, unchanged: int, skipped: int, chargers: int, pruned: int}
     */
    public function hydrateFromPlnSplu(): array
    {
        $points = PlnSpluPoint::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('id')
            ->get();

        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'chargers' => 0, 'pruned' => 0];
        $aktif = [];

        // Warisan label master: prefetch sekali di awal — external_id → master
        // (kategori_tol/kategori_lokasi/provinsi/kota diwarisi saat hydrate).
        $masterByExternalId = $this->prefetchPlnSpluMasters();

        // Alias penyamaan ejaan: prefetch sekali di awal — alias → nama resmi.
        $aliasByOperator = $this->prefetchProviderAliases();

        DB::connection('ev')->transaction(function () use ($points, $masterByExternalId, $aliasByOperator, &$stats, &$aktif): void {
            foreach ($points as $point) {
                $stats['processed']++;

                $data = $this->buildPlnSpluStationData(
                    $point,
                    $masterByExternalId[$point->external_id] ?? null,
                    $aliasByOperator
                );
                if ($data === null) {
                    $stats['skipped']++;

                    continue;
                }

                [$station, $masterChanged] = $this->upsertCanonicalStation(
                    self::SOURCE_PLN_SPLU,
                    $point->external_id,
                    $data
                );
                $stats[$station->wasRecentlyCreated
                    ? 'created'
                    : ($masterChanged ? 'updated' : 'unchanged')]++;

                [$chargersWritten, $chargersChanged] = $this->replacePlnSpluChargersIfChanged($station, $point);
                if ($chargersChanged) {
                    $stats['chargers'] += $chargersWritten;
                }
                if ($chargersChanged && ! $station->wasRecentlyCreated) {
                    $station->touch();
                }

                $aktif[] = $point->external_id;
            }

            // Canonical pln_splu SEPENUHNYA turunan staging valid: bila tidak
            // ada titik ber-koordinat, semua baris canonical source ini
            // di-prune. Prune tidak terkait status kurasi (REVISI per-provider).
            $prune = ChargingStation::query()->where('source', self::SOURCE_PLN_SPLU);
            if ($aktif !== []) {
                $prune->whereNotIn('source_station_id', $aktif);
            }
            $stats['pruned'] = $prune->delete();
        });

        return $stats;
    }

    /**
     * Prefetch match pln↔pln_splu sekali di awal hydrate: external_id →
     * baris master canonical pln (satu query match + satu query master).
     * Master yang sudah terhapus → null (dilewati, fallback heuristik).
     *
     * @return array<string, ChargingStation|null>
     */
    private function prefetchPlnSpluMasters(): array
    {
        $map = PlnSpluMasterMatch::query()
            ->pluck('master_station_id', 'pln_splu_external_id');
        if ($map->isEmpty()) {
            return [];
        }

        $masters = ChargingStation::query()
            ->whereIn('id', $map->unique()->values())
            ->get()
            ->keyBy('id');

        $out = [];
        foreach ($map as $externalId => $masterId) {
            $out[(string) $externalId] = $masters->get($masterId);
        }

        return $out;
    }

    /**
     * Prefetch alias provider sekali di awal hydrate — delegasi ke
     * ProviderAlias::petaAlias() (normalisasi lowercase-trim + guard hasTable).
     *
     * @return array<string, string>
     */
    private function prefetchProviderAliases(): array
    {
        return ProviderAlias::petaAlias();
    }

    /**
     * Provider jalur pln_splu — APPROVAL-GATED (Task B): lookup by nama
     * saja, TIDAK auto-create (voltron/terra dsb. tetap auto-create via
     * resolveVoltronProvider). Belum ada providernya → [null, nama]:
     * provider_id null tidak menghalangi gate serving (match provider_name)
     * dan menyembunyikan provider dari /providers sampai di-approve
     * (operator-approve = satu pintu lahirnya Provider baru).
     *
     * @return array{0: string|null, 1: string}
     */
    private function resolvePlnSpluProvider(?string $operator): array
    {
        $nama = trim((string) $operator) ?: 'UNKNOWN';

        $provider = Provider::query()->where('name', $nama)->first();

        return [$provider?->id, $nama];
    }

    /**
     * Hydrate stasiun Terra Charge (terra_charge_points) ke charging_stations
     * (source='terra_charge'). Pola sama dgn hydrateFromVoltron.
     *
     * @return array{processed: int, created: int, updated: int, unchanged: int, skipped: int, chargers: int, pruned: int}
     */
    public function hydrateFromTerraCharge(): array
    {
        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'chargers' => 0, 'pruned' => 0];
        $activeTerraIds = [];

        $points = TerraChargePoint::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('id')
            ->get();

        DB::connection('ev')->transaction(function () use ($points, &$stats, &$activeTerraIds): void {
            foreach ($points as $point) {
                $stats['processed']++;

                $data = $this->buildTerraChargeStationData($point);
                if ($data === null) {
                    $stats['skipped']++;

                    continue;
                }

                [$canonical, $masterChanged] = $this->upsertCanonicalStation(
                    self::SOURCE_TERRA_CHARGE,
                    $point->external_id,
                    $data
                );
                $stats[$canonical->wasRecentlyCreated
                    ? 'created'
                    : ($masterChanged ? 'updated' : 'unchanged')]++;

                [$chargersWritten, $chargersChanged] = $this->replaceTerraChargersIfChanged($canonical, $point);
                if ($chargersChanged) {
                    $stats['chargers'] += $chargersWritten;
                }

                if ($chargersChanged && ! $canonical->wasRecentlyCreated) {
                    $canonical->touch();
                }

                $activeTerraIds[] = $point->external_id;
            }
        });

        if ($points->isNotEmpty() && $activeTerraIds === []) {
            // Semua titik snapshot ada tapi SEMUA di-skip (tidak layak
            // hydrate) → tanpa titik aktif. Prune di-skip agar snapshot
            // yang tidak layak tidak menghapus SEMUA station source ini.
            $stats['pruned'] = 0;
        } else {
            $stats['pruned'] = ChargingStation::query()
                ->where('source', self::SOURCE_TERRA_CHARGE)
                ->when($activeTerraIds !== [], fn ($q) => $q->whereNotIn('source_station_id', $activeTerraIds))
                ->delete();
        }

        return $stats;
    }

    /**
     * Hydrate stasiun E-Charge International (echarge_intl_points) ke
     * charging_stations (source='echarge_intl'). Pola sama dgn
     * hydrateFromTerraCharge.
     *
     * @return array{processed: int, created: int, updated: int, unchanged: int, skipped: int, chargers: int, pruned: int}
     */
    public function hydrateFromEchargeIntl(): array
    {
        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'chargers' => 0, 'pruned' => 0];
        $activeEchargeIds = [];

        $points = EchargeIntlPoint::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('id')
            ->get();

        DB::connection('ev')->transaction(function () use ($points, &$stats, &$activeEchargeIds): void {
            foreach ($points as $point) {
                $stats['processed']++;

                $data = $this->buildEchargeIntlStationData($point);
                if ($data === null) {
                    $stats['skipped']++;

                    continue;
                }

                [$canonical, $masterChanged] = $this->upsertCanonicalStation(
                    self::SOURCE_ECHARGE_INTL,
                    $point->external_id,
                    $data
                );
                $stats[$canonical->wasRecentlyCreated
                    ? 'created'
                    : ($masterChanged ? 'updated' : 'unchanged')]++;

                [$chargersWritten, $chargersChanged] = $this->replaceEchargeChargersIfChanged($canonical, $point);
                if ($chargersChanged) {
                    $stats['chargers'] += $chargersWritten;
                }

                if ($chargersChanged && ! $canonical->wasRecentlyCreated) {
                    $canonical->touch();
                }

                $activeEchargeIds[] = $point->external_id;
            }
        });

        if ($points->isNotEmpty() && $activeEchargeIds === []) {
            // Semua titik snapshot ada tapi SEMUA di-skip (tidak layak
            // hydrate) → tanpa titik aktif. Prune di-skip agar snapshot
            // yang tidak layak tidak menghapus SEMUA station source ini.
            $stats['pruned'] = 0;
        } else {
            $stats['pruned'] = ChargingStation::query()
                ->where('source', self::SOURCE_ECHARGE_INTL)
                ->when($activeEchargeIds !== [], fn ($q) => $q->whereNotIn('source_station_id', $activeEchargeIds))
                ->delete();
        }

        return $stats;
    }

    /**
     * Hydrate stasiun iGreen+ (igreen_points) ke charging_stations
     * (source='igreen'). Pola sama dgn hydrateFromEchargeIntl.
     *
     * @return array{processed: int, created: int, updated: int, unchanged: int, skipped: int, chargers: int, pruned: int}
     */
    public function hydrateFromIgreen(): array
    {
        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'chargers' => 0, 'pruned' => 0];
        $activeIgreenIds = [];

        $points = IgreenPoint::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('id')
            ->get();

        DB::connection('ev')->transaction(function () use ($points, &$stats, &$activeIgreenIds): void {
            foreach ($points as $point) {
                $stats['processed']++;

                $data = $this->buildIgreenStationData($point);
                if ($data === null) {
                    $stats['skipped']++;

                    continue;
                }

                [$canonical, $masterChanged] = $this->upsertCanonicalStation(
                    self::SOURCE_IGREEN,
                    $point->external_id,
                    $data
                );
                $stats[$canonical->wasRecentlyCreated
                    ? 'created'
                    : ($masterChanged ? 'updated' : 'unchanged')]++;

                [$chargersWritten, $chargersChanged] = $this->replaceIgreenChargersIfChanged($canonical, $point);
                if ($chargersChanged) {
                    $stats['chargers'] += $chargersWritten;
                }

                if ($chargersChanged && ! $canonical->wasRecentlyCreated) {
                    $canonical->touch();
                }

                $activeIgreenIds[] = $point->external_id;
            }
        });

        if ($points->isNotEmpty() && $activeIgreenIds === []) {
            // Semua titik snapshot ada tapi SEMUA di-skip (tidak layak
            // hydrate) → tanpa titik aktif. Prune di-skip agar snapshot
            // yang tidak layak tidak menghapus SEMUA station source ini.
            $stats['pruned'] = 0;
        } else {
            $stats['pruned'] = ChargingStation::query()
                ->where('source', self::SOURCE_IGREEN)
                ->when($activeIgreenIds !== [], fn ($q) => $q->whereNotIn('source_station_id', $activeIgreenIds))
                ->delete();
        }

        return $stats;
    }

    /**
     * Hydrate stasiun Arista Power (arista_points) ke charging_stations
     * (source='arista'). Pola sama dgn hydrateFromIgreen.
     *
     * @return array{processed: int, created: int, updated: int, unchanged: int, skipped: int, chargers: int, pruned: int}
     */
    public function hydrateFromArista(): array
    {
        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'chargers' => 0, 'pruned' => 0];
        $activeAristaIds = [];

        $points = AristaPoint::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('id')
            ->get();

        DB::connection('ev')->transaction(function () use ($points, &$stats, &$activeAristaIds): void {
            foreach ($points as $point) {
                $stats['processed']++;

                $data = $this->buildAristaStationData($point);
                if ($data === null) {
                    $stats['skipped']++;

                    continue;
                }

                [$canonical, $masterChanged] = $this->upsertCanonicalStation(
                    self::SOURCE_ARISTA,
                    $point->external_id,
                    $data
                );
                $stats[$canonical->wasRecentlyCreated
                    ? 'created'
                    : ($masterChanged ? 'updated' : 'unchanged')]++;

                [$chargersWritten, $chargersChanged] = $this->replaceAristaChargersIfChanged($canonical, $point);
                if ($chargersChanged) {
                    $stats['chargers'] += $chargersWritten;
                }

                if ($chargersChanged && ! $canonical->wasRecentlyCreated) {
                    $canonical->touch();
                }

                $activeAristaIds[] = $point->external_id;
            }
        });

        if ($points->isNotEmpty() && $activeAristaIds === []) {
            // Semua titik snapshot ada tapi SEMUA di-skip (tidak layak
            // hydrate) → tanpa titik aktif. Prune di-skip agar snapshot
            // yang tidak layak tidak menghapus SEMUA station source ini.
            $stats['pruned'] = 0;
        } else {
            $stats['pruned'] = ChargingStation::query()
                ->where('source', self::SOURCE_ARISTA)
                ->when($activeAristaIds !== [], fn ($q) => $q->whereNotIn('source_station_id', $activeAristaIds))
                ->delete();
        }

        return $stats;
    }

    /**
     * Bangun data kanonik untuk satu titik Arista Power. Return null bila
     * tidak layak di-serving (tanpa nama / tanpa konektor valid — titik
     * agregat "PLN Mobile" tanpa charger terkelola Arista di-skip). Tarif
     * provider-native dari blob arista (harga: per kWh + PPN + PBJT-TL +
     * service fee); availability dari hitungan gun DC/AC snapshot.
     */
    private function buildAristaStationData(AristaPoint $point): ?array
    {
        $namaLokasi = trim((string) $point->nama);
        if ($namaLokasi === '') {
            return null;
        }

        $rows = $this->chargerGroups($point->konektor);
        $totalKonektor = (int) array_sum(array_map(fn ($row) => $row['jumlah_konektor'], $rows));
        if ($totalKonektor === 0) {
            return null;
        }

        $primaryType = $this->resolvePrimaryTypeCharge(
            array_map(fn ($row) => $row['type_charge'], $rows)
        );

        $counts = $this->aristaGunCounts($point);

        [$providerId, $providerName] = $this->resolveVoltronProvider($point->operator);

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $point->alamat,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'kode_provinsi' => null,
            'provinsi' => $this->normalizeOcmRegion($point->provinsi),
            'kabupaten_kota' => $this->normalizeOcmRegion($point->kota),
            'kategori_tol' => null,
            'kategori_lokasi' => null,
            'toll_category' => $this->resolveTollCategory(null, $namaLokasi, $point->alamat),
            'location_category' => $this->resolveLocationCategory(null, $namaLokasi, $point->alamat),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => count($rows),
            'total_konektor' => $totalKonektor,
            'nama_badan_usaha' => $point->operator,
            'provider_id' => $providerId,
            'provider_name' => $providerName,
            'harga_pengisian' => null,
            'harga_layanan' => null,
            'tarif' => $this->tarifStasiunArista($point),
            'availability_level' => $this->computeAvailabilityLevel(
                $counts['available'], 0, $counts['charging'], $totalKonektor
            ),
            'available_count' => $counts['available'],
            'charging_count' => $counts['charging'],
            'finishing_count' => 0,
            'status_updated_at' => $point->diambil_pada,
            'country_code' => 'ID',
            'raw_payload' => $point->raw_payload ?? ['external_id' => $point->external_id],
        ];
    }

    /**
     * Hitungan konektor per status dari blob gun Arista (dc/ac × total/free/
     * charging) — sumber lebih akurat daripada kolom konektor (status-nya
     * per (tipe, daya) bukan per unit). Fallback availabilityCounts() bila
     * gun tidak ada.
     *
     * @return array{available: int, charging: int}
     */
    private function aristaGunCounts(AristaPoint $point): array
    {
        $gun = is_array($point->raw_payload['arista']['gun'] ?? null)
            ? $point->raw_payload['arista']['gun'] : [];

        $available = (int) ($gun['dc_free'] ?? 0) + (int) ($gun['ac_free'] ?? 0);
        $charging = (int) ($gun['dc_charging'] ?? 0) + (int) ($gun['ac_charging'] ?? 0);

        if ($available === 0 && $charging === 0
            && ((int) ($gun['dc_total'] ?? 0) + (int) ($gun['ac_total'] ?? 0)) === 0) {
            return $this->availabilityCounts($point->konektor);
        }

        return ['available' => $available, 'charging' => $charging];
    }

    /**
     * Tarif stasiun Arista (provider-native): harga per kWh + breakdown
     * PPN/PBJT-TL/service fee dari konektor ber-tarif pertama snapshot
     * (DC dipilih dulu). Bentuk tarif mengikuti pola Terra/E-Charge/iGreen:
     * harga_per_kwh + breakdown.
     */
    private function tarifStasiunArista(AristaPoint $point): ?array
    {
        $blob = is_array($point->raw_payload['arista']['harga'] ?? null)
            ? $point->raw_payload['arista']['harga'] : [];

        if (! is_numeric($blob['per_kwh'] ?? null)) {
            return null;
        }

        $tarif = [
            'harga_per_kwh' => (float) $blob['per_kwh'],
            'currency' => 'Rp',
        ];

        $breakdown = [];
        foreach (['ppn', 'pbjttl', 'service_fee'] as $kunci) {
            if (is_numeric($blob[$kunci] ?? null)) {
                $breakdown[$kunci] = (float) $blob[$kunci];
            }
        }
        if ($breakdown !== []) {
            $tarif['breakdown'] = $breakdown;
        }

        return $tarif;
    }

    /**
     * Replace child charger Arista HANYA bila berbeda — konektor snapshot
     * berbentuk sama dengan Voltron (nama, daya_kw, jumlah, status).
     *
     * @return array{0: int, 1: bool}
     */
    private function replaceAristaChargersIfChanged(ChargingStation $canonical, AristaPoint $point): array
    {
        return $this->replaceChargersFromKonektorIfChanged($canonical, $point->konektor);
    }

    /**
     * Hydrate titik INVI (source=invi) — pola hydrateFromIgreen. Titik
     * invi_points berkoordinat → upsert charging_stations + replace child
     * charger per box (snapshot INVI punya daya & tarif per plug).
     */
    public function hydrateFromInvi(): array
    {
        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'chargers' => 0, 'pruned' => 0];
        $activeInviIds = [];

        $points = InviPoint::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('id')
            ->get();

        DB::connection('ev')->transaction(function () use ($points, &$stats, &$activeInviIds): void {
            foreach ($points as $point) {
                $stats['processed']++;

                $data = $this->buildInviStationData($point);
                if ($data === null) {
                    $stats['skipped']++;

                    continue;
                }

                [$canonical, $masterChanged] = $this->upsertCanonicalStation(
                    self::SOURCE_INVI,
                    $point->external_id,
                    $data
                );
                $stats[$canonical->wasRecentlyCreated
                    ? 'created'
                    : ($masterChanged ? 'updated' : 'unchanged')]++;

                [$chargersWritten, $chargersChanged] = $this->replaceInviChargersIfChanged($canonical, $point);
                if ($chargersChanged) {
                    $stats['chargers'] += $chargersWritten;
                }

                if ($chargersChanged && ! $canonical->wasRecentlyCreated) {
                    $canonical->touch();
                }

                $activeInviIds[] = $point->external_id;
            }
        });

        if ($points->isNotEmpty() && $activeInviIds === []) {
            // Semua titik snapshot ada tapi SEMUA di-skip (tidak layak
            // hydrate) → tanpa titik aktif. Prune di-skip agar snapshot
            // yang tidak layak tidak menghapus SEMUA station source ini.
            $stats['pruned'] = 0;
        } else {
            $stats['pruned'] = ChargingStation::query()
                ->where('source', self::SOURCE_INVI)
                ->when($activeInviIds !== [], fn ($q) => $q->whereNotIn('source_station_id', $activeInviIds))
                ->delete();
        }

        return $stats;
    }

    /**
     * Hydration generik jalur provider_points (spec 2026-12-04) — satu
     * metode untuk semua source di spklu.provider_sources_generic; HVT
     * pengguna pertama. Koreografi identik hydrateFromVoltron: muat
     * staging per-source berkoordinat → mapper generik → upsert kanonik →
     * replace charger if changed → prune canonical yang hilang, dengan
     * guard "semua titik di-skip → jangan prune" (snapshot jelek tidak
     * boleh menghapus dataset source itu). Operator di-resolve lewat
     * ProviderAlias (pola hydrateFromPlnSplu) sehingga provider existing
     * dipakai, bukan auto-create.
     *
     * @return array{processed: int, created: int, updated: int, unchanged: int, skipped: int, chargers: int, pruned: int}
     */
    public function hydrateFromProviderSnapshot(string $source): array
    {
        $stats = ['processed' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'chargers' => 0, 'pruned' => 0];
        $activeIds = [];
        $aliasByOperator = $this->prefetchProviderAliases();

        $points = ProviderPoint::query()
            ->where('source', $source)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderBy('id')
            ->get();

        DB::connection('ev')->transaction(function () use ($points, $source, $aliasByOperator, &$stats, &$activeIds): void {
            foreach ($points as $point) {
                $stats['processed']++;

                $data = $this->buildProviderStationData($point, $aliasByOperator, $source);
                if ($data === null) {
                    $stats['skipped']++;

                    continue;
                }

                [$canonical, $masterChanged] = $this->upsertCanonicalStation(
                    $source,
                    $point->external_id,
                    $data
                );
                $stats[$canonical->wasRecentlyCreated
                    ? 'created'
                    : ($masterChanged ? 'updated' : 'unchanged')]++;

                [$chargersWritten, $chargersChanged] =
                    $this->replaceChargersFromKonektorIfChanged($canonical, $point->konektor);
                if ($chargersChanged) {
                    $stats['chargers'] += $chargersWritten;
                }

                if ($chargersChanged && ! $canonical->wasRecentlyCreated) {
                    $canonical->touch();
                }

                $activeIds[] = $point->external_id;
            }
        });

        if ($points->isNotEmpty() && $activeIds === []) {
            $stats['pruned'] = 0;
        } else {
            $stats['pruned'] = ChargingStation::query()
                ->where('source', $source)
                ->when($activeIds !== [], fn ($q) => $q->whereNotIn('source_station_id', $activeIds))
                ->delete();
        }

        return $stats;
    }

    /**
     * Bangun data kanonik untuk satu titik Buzz ID. Return null bila tidak
     * layak di-serving (tanpa nama / tanpa konektor valid). Tarif provider-
     * native (buzz.tarif, pola terra_charge); availability dari status EVSE
     * buzz.evses (fallback konektor snapshot bila evses kosong).
     */
    private function buildBuzzIdStationData(BuzzIdPoint $point): ?array
    {
        $namaLokasi = trim((string) $point->nama);
        if ($namaLokasi === '') {
            return null;
        }

        $rows = $this->chargerGroups($point->konektor);
        $totalKonektor = (int) array_sum(array_map(fn ($row) => $row['jumlah_konektor'], $rows));
        if ($totalKonektor === 0) {
            return null;
        }

        $primaryType = $this->resolvePrimaryTypeCharge(
            array_map(fn ($row) => $row['type_charge'], $rows)
        );

        $buzz = is_array($point->raw_payload['buzz'] ?? null) ? $point->raw_payload['buzz'] : [];
        $counts = $this->buzzEvseCounts($buzz['evses'] ?? null)
            ?? array_merge($this->availabilityCounts($point->konektor), ['finishing' => 0]);

        [$providerId, $providerName] = $this->resolveVoltronProvider($point->operator);

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $point->alamat,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'kode_provinsi' => null, // Buzz tidak menyediakan kode BPS
            'provinsi' => $this->normalizeOcmRegion($point->provinsi),
            'kabupaten_kota' => $this->normalizeOcmRegion($point->kota),
            'kategori_tol' => null,
            'kategori_lokasi' => null,
            'toll_category' => $this->resolveTollCategory(null, $namaLokasi, $point->alamat),
            'location_category' => $this->resolveLocationCategory(null, $namaLokasi, $point->alamat),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => count($rows),
            'total_konektor' => $totalKonektor,
            'nama_badan_usaha' => $point->operator,
            'provider_id' => $providerId,
            'provider_name' => $providerName,
            'harga_pengisian' => null, // Buzz menyediakan tarif provider-native di bawah
            'harga_layanan' => null,
            'tarif' => is_array($buzz['tarif'] ?? null) ? $buzz['tarif'] : null,
            'availability_level' => $this->computeAvailabilityLevel(
                $counts['available'], $counts['finishing'], $counts['charging'], $totalKonektor
            ),
            'available_count' => $counts['available'],
            'charging_count' => $counts['charging'],
            'finishing_count' => $counts['finishing'],
            'status_updated_at' => $point->diambil_pada, // waktu snapshot, bukan live
            'country_code' => 'ID',
            'raw_payload' => $point->raw_payload ?? ['external_id' => $point->external_id],
        ];
    }

    /**
     * Hitung jumlah EVSE Buzz per status — snapshot punya status per-EVSE
     * (available/preparing/charging/finishing/suspendedEV). Status lain hanya
     * masuk total. Return null bila snapshot tak punya daftar evses →
     * pemanggil fallback ke konektor.
     *
     * @return array{available: int, charging: int, finishing: int}|null
     */
    private function buzzEvseCounts($evses): ?array
    {
        if (! is_array($evses)) {
            return null;
        }

        $available = 0;
        $charging = 0;
        $finishing = 0;
        $ada = false;

        foreach ($evses as $evse) {
            if (! is_array($evse)) {
                continue;
            }
            $ada = true;
            $status = strtolower(trim((string) ($evse['status'] ?? '')));

            if ($status === 'available') {
                $available++;
            } elseif ($status === 'charging') {
                $charging++;
            } elseif ($status === 'finishing') {
                $finishing++;
            }
        }

        return $ada ? ['available' => $available, 'charging' => $charging, 'finishing' => $finishing] : null;
    }

    /**
     * Replace child charger Buzz ID HANYA bila berbeda — pola
     * replaceVoltronChargersIfChanged. Identik → nol penulisan (idempoten).
     *
     * @return array{0: int, 1: bool}
     */
    private function replaceBuzzChargersIfChanged(ChargingStation $canonical, BuzzIdPoint $point): array
    {
        $desired = $this->buildDesiredBuzzChargers($point);

        if ($this->buildExistingChargerSnapshot($canonical) == $desired) {
            return [count($desired), false];
        }

        $canonical->chargers()->delete();

        foreach ($desired as $row) {
            ChargingStationCharger::create(
                array_merge($row['charger'], ['station_id' => $canonical->id])
            );
        }

        return [count($desired), true];
    }

    /**
     * Charger box kanonik dari grup konektor Buzz ID — pola
     * buildDesiredVoltronChargers: daya aktual lebih akurat daripada label tier.
     *
     * @return list<array{charger: array<string, mixed>, connectors: list<mixed>}>
     */
    private function buildDesiredBuzzChargers(BuzzIdPoint $point): array
    {
        $desired = [];

        foreach ($this->chargerGroups($point->konektor) as $row) {
            $desired[] = [
                'charger' => [
                    'source_charger_id' => null,
                    'chargerbox_id' => null,
                    'type_charge' => $row['type_charge'],
                    'nama' => $row['nama'],
                    'watt' => $row['daya_kw'] !== null
                        ? rtrim(rtrim(number_format($row['daya_kw'], 1, '.', ''), '0'), '.').' kW'
                        : ($row['type_charge'] !== null ? (self::TYPE_CHARGE_WATT[$row['type_charge']] ?? null) : null),
                    'jumlah_charger' => 1,
                    'jumlah_konektor' => $row['jumlah_konektor'],
                    'icon' => null,
                    'gambar' => null,
                    'harga_pengisian' => null,
                    'harga_layanan' => null,
                ],
                'connectors' => [], // plug individual tidak di-tracking snapshot Buzz
            ];
        }

        return $desired;
    }

    /**
     * Bangun data kanonik untuk satu titik Voltron. Return null bila tidak
     * layak di-serving (tanpa nama / tanpa konektor valid).
     */
    private function buildVoltronStationData(VoltronPoint $point): ?array
    {
        $namaLokasi = trim((string) $point->nama);
        if ($namaLokasi === '') {
            return null;
        }

        $rows = $this->chargerGroups($point->konektor);
        $totalKonektor = (int) array_sum(array_map(fn ($row) => $row['jumlah_konektor'], $rows));
        if ($totalKonektor === 0) {
            return null;
        }

        $primaryType = $this->resolvePrimaryTypeCharge(
            array_map(fn ($row) => $row['type_charge'], $rows)
        );

        $counts = $this->availabilityCounts($point->konektor);

        [$providerId, $providerName] = $this->resolveVoltronProvider($point->operator);

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $point->alamat,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'kode_provinsi' => null, // Voltron tidak menyediakan kode BPS
            'provinsi' => $this->normalizeOcmRegion($point->provinsi),
            'kabupaten_kota' => $this->normalizeOcmRegion($point->kota),
            'kategori_tol' => null,
            'kategori_lokasi' => null,
            'toll_category' => $this->resolveTollCategory(null, $namaLokasi, $point->alamat),
            'location_category' => $this->resolveLocationCategory(null, $namaLokasi, $point->alamat),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => count($rows),
            'total_konektor' => $totalKonektor,
            'nama_badan_usaha' => $point->operator,
            'provider_id' => $providerId,
            'provider_name' => $providerName,
            'harga_pengisian' => null, // Voltron tidak menyediakan tarif di snapshot
            'harga_layanan' => null,
            'availability_level' => $this->computeAvailabilityLevel(
                $counts['available'], 0, $counts['charging'], $totalKonektor
            ),
            'available_count' => $counts['available'],
            'charging_count' => $counts['charging'],
            'finishing_count' => 0,
            'status_updated_at' => $point->diambil_pada, // waktu snapshot, bukan live
            'country_code' => 'ID',
            'raw_payload' => $point->raw_payload ?? ['external_id' => $point->external_id],
        ];
    }

    /**
     * Bangun data kanonik dari satu titik staging generik — bentuk kolom
     * sama dengan voltron_points. Return null bila tidak layak (tanpa
     * nama / tanpa konektor valid). Operator efektif = alias menang;
     * provider existing dipakai, auto-create hanya bila nama benar-benar
     * baru (pola resolveVoltronProvider).
     */
    private function buildProviderStationData(ProviderPoint $point, array $aliasByOperator, string $source): ?array
    {
        $namaLokasi = trim((string) $point->nama);
        if ($namaLokasi === '') {
            return null;
        }

        $rows = $this->chargerGroups($point->konektor);
        $totalKonektor = (int) array_sum(array_map(fn ($row) => $row['jumlah_konektor'], $rows));
        // Source katalog tanpa konektor (spklu.provider_source_catalog_sources;
        // konsumen pertama toyota_astra, keputusan 2026-12-22) tetap di-hydrate:
        // total_konektor 0, tanpa charger box anak (rows kosong), type_charge
        // dari label situs, availability 'unknown'. Source lain: perilaku
        // eksisting (null = staging saja, pola myhyundai dealer).
        $isKatalog = $totalKonektor === 0
            && in_array($source, (array) config('spklu.provider_source_catalog_sources', []), true);
        if ($totalKonektor === 0 && ! $isKatalog) {
            return null;
        }

        $primaryType = $this->resolvePrimaryTypeCharge(
            array_map(fn ($row) => $row['type_charge'], $rows)
        );
        if ($isKatalog) {
            $primaryType ??= $this->deriveCatalogTypeCharge($point);
        }

        $counts = $this->availabilityCounts($point->konektor);

        $operatorResmi = ProviderAlias::resolveName(
            $aliasByOperator,
            trim((string) $point->operator)
                ?: (self::PROVIDER_SNAPSHOT_DEFAULT_OPERATOR[$source] ?? $source)
        );
        [$providerId, $providerName] = $this->resolveProviderSnapshotProvider($operatorResmi);

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $point->alamat,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'kode_provinsi' => null, // snapshot fetch generik tanpa kode BPS
            'provinsi' => $this->normalizeOcmRegion($point->provinsi),
            'kabupaten_kota' => $this->normalizeOcmRegion($point->kota),
            'kategori_tol' => null,
            'kategori_lokasi' => null,
            'toll_category' => $this->resolveTollCategory(null, $namaLokasi, $point->alamat),
            'location_category' => $this->resolveLocationCategory(null, $namaLokasi, $point->alamat),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => count($rows),
            'total_konektor' => $totalKonektor,
            'nama_badan_usaha' => $operatorResmi,
            'provider_id' => $providerId,
            'provider_name' => $providerName,
            'harga_pengisian' => null, // pengayaan tarif = proyek fetch adapter terpisah
            'harga_layanan' => null,
            // Katalog tanpa konektor: 'unknown' eksplisit —
            // computeAvailabilityLevel(0,0,0,0) mengembalikan 'offline' yang
            // salah makna untuk katalog (pola OCM: tanpa status real-time).
            'availability_level' => $isKatalog
                ? 'unknown'
                : $this->computeAvailabilityLevel(
                    $counts['available'], 0, $counts['charging'], $totalKonektor
                ),
            'available_count' => $counts['available'],
            'charging_count' => $counts['charging'],
            'finishing_count' => 0,
            'status_updated_at' => $point->diambil_pada, // waktu snapshot, bukan live
            'country_code' => 'ID',
            'raw_payload' => $point->raw_payload ?? ['external_id' => $point->external_id],
        ];
    }

    /**
     * Type_charge titik katalog situs kampanye (source di whitelist
     * spklu.provider_source_catalog_sources; konsumen pertama toyota_astra).
     * Hanya label milik situs yang jelas dipetakan — "Ultra Fast Charging
     * Stations" → "Ultra Fast Charging". Label "Charging Station" (fast/all)
     * tidak dipetakan ke tier mana pun secara jujur (null): sumber tidak
     * menyediakan daya, men-tebak tier = mengarang data.
     */
    private function deriveCatalogTypeCharge(ProviderPoint $point): ?string
    {
        $tipe = mb_strtolower(trim((string) ($point->raw_payload['toyota']['type'] ?? '')));

        return $tipe === 'ultra_fast' ? 'Ultra Fast Charging' : null;
    }

    /**
     * Resolusi provider jalur generik — lookup nama resmi (hasil alias),
     * auto-create bila benar-benar baru (pola resolveVoltronProvider).
     *
     * @return array{0: int|string, 1: string}
     */
    private function resolveProviderSnapshotProvider(string $namaResmi): array
    {
        $provider = Provider::query()->where('name', $namaResmi)->first();
        if ($provider === null) {
            $provider = Provider::query()->create(['name' => $namaResmi, 'status' => 1]);
        }

        return [$provider->id, $provider->name];
    }

    /** Heuristik titik tol tanpa match master: rest-area / ruas tol / km. */
    private const REST_AREA_PATTERN = '/\b(rest\s*area|ruas\s*tol|tol\b|km\s?\d+)/i';

    /**
     * Bangun data kanonik untuk satu titik pln_splu. Return null bila tidak
     * layak di-serving (tanpa nama / tanpa konektor valid). Operator efektif
     * (manual menang atas raw) menjadi provider via resolver yang sama.
     *
     * Warisan label (Task A kurasi 2026-12-01): bila titik punya match
     * master (canonical pln), kategori_tol/kategori_lokasi/provinsi/kota
     * diwarisi — nilai master menang hanya bila terisi; tanpa match,
     * kategori_tol fallback heuristik rest-area dari nama/alamat.
     */
    private function buildPlnSpluStationData(PlnSpluPoint $point, ?ChargingStation $master = null, array $aliasByOperator = []): ?array
    {
        $namaLokasi = trim((string) $point->nama);
        if ($namaLokasi === '') {
            return null;
        }

        $dayaLokasi = $this->plnSpluDayaLokasi($point);

        $rows = $this->chargerGroups($point->konektor, $dayaLokasi);
        $totalKonektor = (int) array_sum(array_map(fn ($row) => $row['jumlah_konektor'], $rows));

        $primaryType = $this->resolvePrimaryTypeCharge(
            array_map(fn ($row) => $row['type_charge'], $rows)
        );

        // Titik tanpa baris konektor: tetap derive dari daya lokasi agar
        // tidak NULL (filter kecepatan mobile membuang type_charge NULL).
        $primaryType ??= $this->deriveCanonicalTypeFromPower($dayaLokasi);

        $counts = $this->availabilityCounts($point->konektor);

        // Alias penyamaan ejaan dipetakan SEBELUM resolusi provider —
        // provider_id/provider_name/nama_badan_usaha memakai nama resmi.
        $operatorResmi = ProviderAlias::resolveName($aliasByOperator, $point->operator_efektif);
        [$providerId, $providerName] = $this->resolvePlnSpluProvider($operatorResmi);

        // Default dari titik; master ter-match menimpa bila terisi.
        $kategoriTol = null;
        $kategoriLokasi = null;
        $provinsi = $this->normalizeOcmRegion($point->provinsi);
        $kabupatenKota = $this->normalizeOcmRegion($point->kota);

        if ($master !== null) {
            $kategoriTol = $this->isiWarisan($master->kategori_tol, $kategoriTol);
            $kategoriLokasi = $this->isiWarisan($master->kategori_lokasi, $kategoriLokasi);
            $provinsi = $this->isiWarisan($master->provinsi, $provinsi);
            $kabupatenKota = $this->isiWarisan($master->kabupaten_kota, $kabupatenKota);
        }

        // Heuristik rest-area hanya bila kategori_tol masih kosong.
        if ($kategoriTol === null
            && preg_match(self::REST_AREA_PATTERN, $namaLokasi.' '.($point->alamat ?? ''))) {
            $kategoriTol = 'TOL';
        }

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $point->alamat,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'kode_provinsi' => null, // Charge.IN tidak menyediakan kode BPS
            'provinsi' => $provinsi,
            'kabupaten_kota' => $kabupatenKota,
            'kategori_tol' => $kategoriTol,
            'kategori_lokasi' => $kategoriLokasi,
            'toll_category' => $this->resolveTollCategory(null, $namaLokasi, $point->alamat),
            'location_category' => $this->resolveLocationCategory(null, $namaLokasi, $point->alamat),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => count($rows),
            'total_konektor' => $totalKonektor,
            'nama_badan_usaha' => $operatorResmi,
            'provider_id' => $providerId,
            'provider_name' => $providerName,
            'harga_pengisian' => null, // Charge.IN tidak menyediakan tarif
            'harga_layanan' => null,
            'availability_level' => $this->computeAvailabilityLevel(
                $counts['available'], 0, $counts['charging'], $totalKonektor
            ),
            'available_count' => $counts['available'],
            'charging_count' => $counts['charging'],
            'finishing_count' => 0,
            'status_updated_at' => $point->diambil_pada,
            'country_code' => 'ID',
            'raw_payload' => $point->raw_payload ?? ['external_id' => $point->external_id],
        ];
    }

    /**
     * Daya level lokasi pln_splu (raw_payload.pln_splu.daya_kw — hasil parse
     * DAYA_SPKLU di fetch_pln_splu). Float > 0, selain itu null. Dipakai
     * sebagai fallback type_charge/watt karena API PLN tidak memberi daya
     * per konektor.
     */
    private function plnSpluDayaLokasi(PlnSpluPoint $point): ?float
    {
        $raw = $point->raw_payload['pln_splu']['daya_kw'] ?? null;
        $kw = is_numeric($raw) ? (float) $raw : null;

        return ($kw !== null && $kw > 0) ? $kw : null;
    }

    /** Nilai warisan master dipakai hanya bila terisi (non-null, non-empty). */
    private function isiWarisan(mixed $dariMaster, mixed $fallback): mixed
    {
        $s = trim((string) $dariMaster);

        return $s !== '' ? $s : $fallback;
    }

    /**
     * Bangun data kanonik untuk satu titik Terra Charge. Return null bila tidak
     * layak di-serving (tanpa nama / tanpa konektor valid).
     */
    private function buildTerraChargeStationData(TerraChargePoint $point): ?array
    {
        $namaLokasi = trim((string) $point->nama);
        if ($namaLokasi === '') {
            return null;
        }

        $rows = $this->chargerGroups($point->konektor);
        $totalKonektor = (int) array_sum(array_map(fn ($row) => $row['jumlah_konektor'], $rows));
        if ($totalKonektor === 0) {
            return null;
        }

        $primaryType = $this->resolvePrimaryTypeCharge(
            array_map(fn ($row) => $row['type_charge'], $rows)
        );

        $counts = $this->availabilityCounts($point->konektor);

        [$providerId, $providerName] = $this->resolveVoltronProvider($point->operator);

        $hargaStasiun = is_array($point->raw_payload['terra_charge']['harga_stasiun'] ?? null)
            ? $point->raw_payload['terra_charge']['harga_stasiun']
            : null;

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $point->alamat,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'kode_provinsi' => null,
            'provinsi' => $this->normalizeOcmRegion($point->provinsi),
            'kabupaten_kota' => $this->normalizeOcmRegion($point->kota),
            'kategori_tol' => null,
            'kategori_lokasi' => null,
            'toll_category' => $this->resolveTollCategory(null, $namaLokasi, $point->alamat),
            'location_category' => $this->resolveLocationCategory(null, $namaLokasi, $point->alamat),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => count($rows),
            'total_konektor' => $totalKonektor,
            'nama_badan_usaha' => $point->operator,
            'provider_id' => $providerId,
            'provider_name' => $providerName,
            'harga_pengisian' => null,
            'harga_layanan' => null,
            'tarif' => $hargaStasiun,
            'availability_level' => $this->computeAvailabilityLevel(
                $counts['available'], 0, $counts['charging'], $totalKonektor
            ),
            'available_count' => $counts['available'],
            'charging_count' => $counts['charging'],
            'finishing_count' => 0,
            'status_updated_at' => $point->diambil_pada,
            'country_code' => 'ID',
            'raw_payload' => $point->raw_payload ?? ['external_id' => $point->external_id],
        ];
    }

    /**
     * Bangun data kanonik untuk satu titik E-Charge International. Return null
     * bila tidak layak di-serving (tanpa nama / tanpa konektor valid). Tarif
     * provider-native dari blob echarge (elect_fee_idr + service_fee_idr,
     * fee seragam per stasiun).
     */
    private function buildEchargeIntlStationData(EchargeIntlPoint $point): ?array
    {
        $namaLokasi = trim((string) $point->nama);
        if ($namaLokasi === '') {
            return null;
        }

        $rows = $this->chargerGroups($point->konektor);
        $totalKonektor = (int) array_sum(array_map(fn ($row) => $row['jumlah_konektor'], $rows));
        if ($totalKonektor === 0) {
            return null;
        }

        $primaryType = $this->resolvePrimaryTypeCharge(
            array_map(fn ($row) => $row['type_charge'], $rows)
        );

        $counts = $this->availabilityCounts($point->konektor);

        [$providerId, $providerName] = $this->resolveVoltronProvider($point->operator);

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $point->alamat,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'kode_provinsi' => null,
            'provinsi' => $this->normalizeOcmRegion($point->provinsi),
            'kabupaten_kota' => $this->normalizeOcmRegion($point->kota),
            'kategori_tol' => null,
            'kategori_lokasi' => null,
            'toll_category' => $this->resolveTollCategory(null, $namaLokasi, $point->alamat),
            'location_category' => $this->resolveLocationCategory(null, $namaLokasi, $point->alamat),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => count($rows),
            'total_konektor' => $totalKonektor,
            'nama_badan_usaha' => $point->operator,
            'provider_id' => $providerId,
            'provider_name' => $providerName,
            'harga_pengisian' => null,
            'harga_layanan' => null,
            'tarif' => $this->tarifStasiunEcharge($point),
            'availability_level' => $this->computeAvailabilityLevel(
                $counts['available'], 0, $counts['charging'], $totalKonektor
            ),
            'available_count' => $counts['available'],
            'charging_count' => $counts['charging'],
            'finishing_count' => 0,
            'status_updated_at' => $point->diambil_pada,
            'country_code' => 'ID',
            'raw_payload' => $point->raw_payload ?? ['external_id' => $point->external_id],
        ];
    }

    /**
     * Group konektor snapshot Voltron per (nama, daya) menjadi baris charger
     * — dua entry konektor identik digabung menjadi satu box dgn jumlah.
     *
     * @return list<array{nama: string, daya_kw: float|null, jumlah_konektor: int, type_charge: string|null, tipe: string|null}>
     */
    private function chargerGroups($konektor, ?float $fallbackDayaKw = null): array
    {
        $groups = [];

        // Komposisi snapshot: ada konektor AC saja? Dipakai guard simetris
        // warisan daya di bawah (stasiun mixed AC+DC).
        $adaKonektorAc = false;
        foreach ((array) $konektor as $kon) {
            if (is_array($kon) && $this->isAcOnlyConnectorName(trim((string) ($kon['nama'] ?? '')))) {
                $adaKonektorAc = true;
                break;
            }
        }

        foreach ((array) $konektor as $kon) {
            if (! is_array($kon)) {
                continue;
            }

            $nama = trim((string) ($kon['nama'] ?? ''));
            $dayaKw = is_numeric($kon['daya_kw'] ?? null) ? (float) $kon['daya_kw'] : null;

            // Fallback daya level lokasi (pln_splu: API hanya memberi
            // DAYA_SPKLU per lokasi, bukan per konektor) — konektor tanpa
            // daya mewarisi daya lokasi agar type_charge & watt tetap terisi.
            // Guard fisik dua arah (angka daya hanya mewarisi konektor yang
            // arusnya cocok dgn maknanya):
            //  1. AC saja tidak mewarisi daya DC tinggi >22 kW (kasus Starvo
            //     SCBD: AC Type 2 ikut terlabel "Ultra Fast 120 kW" dari daya
            //     CCS2 di lokasi sama).
            //  2. Konektor DC tidak mewarisi daya AC lokasi ≤22 kW di stasiun
            //     mixed (kasus Mahkamah Konstitusi 2026-12-21: CCS2 ikut
            //     terlabel "Medium 22 kW" dari daya sisi AC; unit DC besar
            //     tidak terwakili di API). Stasiun DC-only tetap mewarisi —
            //     DAYA_SPKLU memang merujuk satu-satunya tipe konektor.
            if ($dayaKw === null && $fallbackDayaKw !== null) {
                $blokir = ($fallbackDayaKw > 22 && $this->isAcOnlyConnectorName($nama))
                    || ($fallbackDayaKw <= 22 && $adaKonektorAc && $this->isDcConnectorName($nama));
                if (! $blokir) {
                    $dayaKw = $fallbackDayaKw;
                }
            }
            $key = strtolower($nama).'|'.($dayaKw === null ? '' : number_format($dayaKw, 2, '.', ''));

            $tipe = isset($kon['tipe']) && is_string($kon['tipe']) && trim($kon['tipe']) !== ''
                ? trim($kon['tipe']) : null;

            if (! isset($groups[$key])) {
                $groups[$key] = [
                    'nama' => $nama,
                    'daya_kw' => $dayaKw,
                    'jumlah_konektor' => 0,
                    'tipe' => $tipe,
                ];
            } elseif ($groups[$key]['tipe'] === null && $tipe !== null) {
                $groups[$key]['tipe'] = $tipe;
            }
            $groups[$key]['jumlah_konektor'] += max(1, (int) ($kon['jumlah'] ?? 1));
        }

        return array_map(function ($group) {
            return array_merge($group, [
                // Prioritas tier (REVISI 2026-12-07): daya aktual paling
                // presisi → label `tipe` klasifikasi API snapshot → kelas
                // konservatif dari nama konektor. Tanpa ketiganya tetap null
                // (station tak terdeteksi chip kecepatan, pola lama).
                'type_charge' => $this->deriveCanonicalTypeFromPower($group['daya_kw'])
                    ?? $group['tipe']
                    ?? $this->kelasDariNamaKonektor($group['nama']),
            ]);
        }, array_values($groups));
    }

    /**
     * True bila nama konektor jelas hanya AC (Type 2 / AC) tanpa penanda DC
     * (CCS/CHAdeMO/GBT/DC). Dipakai agar AC Type 2 tidak mewarisi daya DC
     * level lokasi (mis. 120 kW) ketika snapshot tidak merinci daya per plug.
     */
    private function isAcOnlyConnectorName(string $nama): bool
    {
        $k = strtolower($nama);

        return (bool) preg_match('/type\s*2|type2|\bac\b/', $k)
            && ! preg_match('/ccs|chademo|gbt|\bdc\b/', $k);
    }

    /**
     * True bila nama konektor jelas DC (CCS/CHAdeMO/GBT/DC) — kebalikan fisik
     * isAcOnlyConnectorName. Dipakai guard warisan daya: di stasiun mixed,
     * daya lokasi ≤22 kW (sisi AC) tidak boleh diturunkan ke konektor DC.
     */
    private function isDcConnectorName(string $nama): bool
    {
        return (bool) preg_match('/ccs|chademo|gbt|\bdc\b/', strtolower($nama));
    }

    /**
     * Kelas tier konservatif dari nama konektor — dipakai hanya bila snapshot
     * tidak menyediakan daya maupun label `tipe`. DC (CCS/CHAdeMO/GBT) diberi
     * kelas lantai 'Fast Charging' (25–50 kW DC); AC (Type 2) 'Medium
     * Charging' (≤22 kW AC). Nama asing → null (tetap tak terdeteksi).
     */
    private function kelasDariNamaKonektor(string $nama): ?string
    {
        $k = strtolower($nama);

        if (preg_match('/ccs|chademo|gbt|\bdc\b/', $k)) {
            return 'Fast Charging';
        }

        if (preg_match('/type\s*2|type2|\bac\b/', $k)) {
            return 'Medium Charging';
        }

        return null;
    }

    /**
     * Hitung jumlah konektor per status snapshot (Available/Charging).
     * Status lain (Unavailable/Offline/unknown) hanya masuk total.
     */
    private function availabilityCounts($konektor): array
    {
        $available = 0;
        $charging = 0;

        foreach ((array) $konektor as $kon) {
            if (! is_array($kon)) {
                continue;
            }
            $jumlah = max(1, (int) ($kon['jumlah'] ?? 1));
            $status = strtolower(trim((string) ($kon['status'] ?? '')));

            if ($status === 'available') {
                $available += $jumlah;
            } elseif ($status === 'charging') {
                $charging += $jumlah;
            }
        }

        return ['available' => $available, 'charging' => $charging];
    }

    /**
     * Row provider Voltron — auto-create bila belum ada (id UUID via HasUuids).
     * Operator snapshot selalu 'Voltron', tapi tetap dipakai verbatim agar
     * rename operator di sumber ikut.
     *
     * @return array{0: string|null, 1: string}
     */
    private function resolveVoltronProvider(?string $operator): array
    {
        $nama = trim((string) $operator) ?: 'Voltron';

        $provider = Provider::query()->where('name', $nama)->first();
        if ($provider === null) {
            $provider = Provider::query()->create(['name' => $nama, 'status' => 1]);
        }

        return [$provider->id, $provider->name];
    }

    /**
     * Replace child charger Voltron HANYA bila berbeda — pola
     * replaceOcmChargersIfChanged. Identik → nol penulisan (idempoten).
     *
     * @return array{0: int, 1: bool}
     */
    private function replaceVoltronChargersIfChanged(ChargingStation $canonical, VoltronPoint $point): array
    {
        return $this->replaceChargersFromKonektorIfChanged($canonical, $point->konektor);
    }

    /**
     * Replace child charger pln_splu — konektor snapshot berbentuk sama
     * dengan Voltron (nama, daya_kw, jumlah, status).
     *
     * @return array{0: int, 1: bool}
     */
    private function replacePlnSpluChargersIfChanged(ChargingStation $canonical, PlnSpluPoint $point): array
    {
        return $this->replaceChargersFromKonektorIfChanged(
            $canonical, $point->konektor, $this->plnSpluDayaLokasi($point)
        );
    }

    /**
     * Replace child charger generik dari snapshot konektor HANYA bila
     * berbeda — identik → nol penulisan (idempoten).
     *
     * @return array{0: int, 1: bool}
     */
    private function replaceChargersFromKonektorIfChanged(ChargingStation $canonical, $konektor, ?float $fallbackDayaKw = null): array
    {
        $desired = $this->buildDesiredChargersFromKonektor($konektor, $fallbackDayaKw);

        if ($this->buildExistingChargerSnapshot($canonical) == $desired) {
            return [count($desired), false];
        }

        $canonical->chargers()->delete();

        foreach ($desired as $row) {
            ChargingStationCharger::create(
                array_merge($row['charger'], ['station_id' => $canonical->id])
            );
        }

        return [count($desired), true];
    }

    /**
     * Charger box kanonik dari grup konektor Voltron — pola
     * buildDesiredOcmChargers: daya aktual lebih akurat daripada label tier.
     *
     * @return list<array{charger: array<string, mixed>}>
     */
    private function buildDesiredVoltronChargers(VoltronPoint $point): array
    {
        return $this->buildDesiredChargersFromKonektor($point->konektor);
    }

    /**
     * Charger box kanonik dari snapshot konektor (bentuk Voltron/pln_splu).
     *
     * @return list<array{charger: array<string, mixed>}>
     */
    private function buildDesiredChargersFromKonektor($konektor, ?float $fallbackDayaKw = null): array
    {
        $desired = [];

        foreach ($this->chargerGroups($konektor, $fallbackDayaKw) as $row) {
            $desired[] = [
                'charger' => [
                    'source_charger_id' => null,
                    'chargerbox_id' => null,
                    'type_charge' => $row['type_charge'],
                    'nama' => $row['nama'],
                    'watt' => $row['daya_kw'] !== null
                        ? rtrim(rtrim(number_format($row['daya_kw'], 1, '.', ''), '0'), '.').' kW'
                        : ($row['type_charge'] !== null ? (self::TYPE_CHARGE_WATT[$row['type_charge']] ?? null) : null),
                    'jumlah_charger' => 1,
                    'jumlah_konektor' => $row['jumlah_konektor'],
                    'icon' => null,
                    'gambar' => null,
                    'harga_pengisian' => null,
                    'harga_layanan' => null,
                    // Bentuk snapshot pembanding (buildExistingChargerSnapshot)
                    // selalu memuat kunci tarif — null-kan agar perbandingan
                    // identik dan re-hydrate benar-benar idempoten.
                    'tarif' => null,
                ],
                'connectors' => [], // plug individual tidak di-tracking snapshot
            ];
        }

        return $desired;
    }

    /**
     * Replace child charger Terra HANYA bila berbeda.
     *
     * @return array{0: int, 1: bool}
     */
    private function replaceTerraChargersIfChanged(ChargingStation $canonical, TerraChargePoint $point): array
    {
        $desired = $this->buildDesiredTerraChargers($point);

        if ($this->buildExistingChargerSnapshot($canonical) == $desired) {
            return [count($desired), false];
        }

        $canonical->chargers()->delete();

        foreach ($desired as $row) {
            ChargingStationCharger::create(
                array_merge($row['charger'], ['station_id' => $canonical->id])
            );
        }

        return [count($desired), true];
    }

    /**
     * Charger box kanonik dari grup konektor Terra + tarif provider-native.
     *
     * @return list<array{charger: array<string, mixed>}>
     */
    private function buildDesiredTerraChargers(TerraChargePoint $point): array
    {
        $desired = [];
        $blob = is_array($point->raw_payload['terra_charge'] ?? null)
            ? $point->raw_payload['terra_charge'] : [];
        $hargaPerDevice = is_array($blob['harga'] ?? null) ? $blob['harga'] : [];

        foreach ($this->chargerGroups($point->konektor) as $row) {
            $desired[] = [
                'charger' => [
                    'source_charger_id' => null,
                    'chargerbox_id' => null,
                    'type_charge' => $row['type_charge'],
                    'nama' => $row['nama'],
                    'watt' => $row['daya_kw'] !== null
                        ? rtrim(rtrim(number_format($row['daya_kw'], 1, '.', ''), '0'), '.').' kW'
                        : ($row['type_charge'] !== null ? (self::TYPE_CHARGE_WATT[$row['type_charge']] ?? null) : null),
                    'jumlah_charger' => 1,
                    'jumlah_konektor' => $row['jumlah_konektor'],
                    'icon' => null,
                    'gambar' => null,
                    'harga_pengisian' => null,
                    'harga_layanan' => null,
                    'tarif' => $this->tarifChargerTerra($row, $blob, $hargaPerDevice),
                ],
                'connectors' => [],
            ];
        }

        return $desired;
    }

    /**
     * Replace child charger E-Charge HANYA bila berubah — pola
     * replaceTerraChargersIfChanged. Identik → nol penulisan (idempoten).
     *
     * @return array{0: int, 1: bool}
     */
    private function replaceEchargeChargersIfChanged(ChargingStation $canonical, EchargeIntlPoint $point): array
    {
        $desired = $this->buildDesiredEchargeChargers($point);

        if ($this->buildExistingChargerSnapshot($canonical) == $desired) {
            return [count($desired), false];
        }

        $canonical->chargers()->delete();

        foreach ($desired as $row) {
            ChargingStationCharger::create(
                array_merge($row['charger'], ['station_id' => $canonical->id])
            );
        }

        return [count($desired), true];
    }

    /**
     * Charger box kanonik dari grup konektor E-Charge + tarif provider-native.
     * Snapshot E-Charge tidak punya daya per plug (daya_kw null) — watt box
     * null, tarif fee seragam stasiun ditempel ke tiap box.
     *
     * @return list<array{charger: array<string, mixed>}>
     */
    private function buildDesiredEchargeChargers(EchargeIntlPoint $point): array
    {
        $desired = [];
        $tarif = $this->tarifStasiunEcharge($point);

        foreach ($this->chargerGroups($point->konektor) as $row) {
            $desired[] = [
                'charger' => [
                    'source_charger_id' => null,
                    'chargerbox_id' => null,
                    'type_charge' => $row['type_charge'],
                    'nama' => $row['nama'],
                    'watt' => $row['daya_kw'] !== null
                        ? rtrim(rtrim(number_format($row['daya_kw'], 1, '.', ''), '0'), '.').' kW'
                        : ($row['type_charge'] !== null ? (self::TYPE_CHARGE_WATT[$row['type_charge']] ?? null) : null),
                    'jumlah_charger' => 1,
                    'jumlah_konektor' => $row['jumlah_konektor'],
                    'icon' => null,
                    'gambar' => null,
                    'harga_pengisian' => null,
                    'harga_layanan' => null,
                    'tarif' => $tarif,
                ],
                'connectors' => [], // plug individual tidak di-tracking snapshot E-Charge
            ];
        }

        return $desired;
    }

    /**
     * Tarif stasiun E-Charge (provider-native): elect_fee_idr = tarif listrik
     * per kWh, service_fee_idr = biaya layanan — fee seragam untuk seluruh
     * plug di stasiun (satu pasang fee per stasiun di API E-Charge). Bentuk
     * tarif mengikuti pola Terra: harga_per_kwh + breakdown.service_fee.
     */
    private function tarifStasiunEcharge(EchargeIntlPoint $point): ?array
    {
        $blob = is_array($point->raw_payload['echarge'] ?? null)
            ? $point->raw_payload['echarge'] : [];

        $electFee = is_numeric($blob['elect_fee_idr'] ?? null) ? (float) $blob['elect_fee_idr'] : null;
        $serviceFee = is_numeric($blob['service_fee_idr'] ?? null) ? (float) $blob['service_fee_idr'] : null;

        if ($electFee === null && $serviceFee === null) {
            return null;
        }

        $tarif = [
            'harga_per_kwh' => $electFee,
            'currency' => 'Rp',
        ];

        if ($serviceFee !== null) {
            $tarif['breakdown'] = ['service_fee' => $serviceFee];
        }

        return $tarif;
    }

    /**
     * Bangun data kanonik untuk satu titik iGreen+. Return null bila tidak
     * layak di-serving (tanpa nama / tanpa konektor valid). Tarif
     * provider-native dari blob igreen (harga[] slot time-of-use: kwh +
     * servis per kWh, terpisah DC/AC); availability dari hitungan gun
     * DC/AC snapshot (dc_free/ac_free = available, *_charging = charging).
     */
    private function buildIgreenStationData(IgreenPoint $point): ?array
    {
        $namaLokasi = trim((string) $point->nama);
        if ($namaLokasi === '') {
            return null;
        }

        $rows = $this->chargerGroups($point->konektor);
        $totalKonektor = (int) array_sum(array_map(fn ($row) => $row['jumlah_konektor'], $rows));
        if ($totalKonektor === 0) {
            return null;
        }

        $primaryType = $this->resolvePrimaryTypeCharge(
            array_map(fn ($row) => $row['type_charge'], $rows)
        );

        $counts = $this->igreenGunCounts($point);

        [$providerId, $providerName] = $this->resolveVoltronProvider($point->operator);

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $point->alamat,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'kode_provinsi' => null,
            'provinsi' => $this->normalizeOcmRegion($point->provinsi),
            'kabupaten_kota' => $this->normalizeOcmRegion($point->kota),
            'kategori_tol' => null,
            'kategori_lokasi' => null,
            'toll_category' => $this->resolveTollCategory(null, $namaLokasi, $point->alamat),
            'location_category' => $this->resolveLocationCategory(null, $namaLokasi, $point->alamat),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => count($rows),
            'total_konektor' => $totalKonektor,
            'nama_badan_usaha' => $point->operator,
            'provider_id' => $providerId,
            'provider_name' => $providerName,
            'harga_pengisian' => null,
            'harga_layanan' => null,
            'tarif' => $this->tarifStasiunIgreen($point, $this->igreenGrupDc($rows)),
            'availability_level' => $this->computeAvailabilityLevel(
                $counts['available'], 0, $counts['charging'], $totalKonektor
            ),
            'available_count' => $counts['available'],
            'charging_count' => $counts['charging'],
            'finishing_count' => 0,
            'status_updated_at' => $point->diambil_pada,
            'country_code' => 'ID',
            'raw_payload' => $point->raw_payload ?? ['external_id' => $point->external_id],
        ];
    }

    /**
     * Hitungan konektor per status dari blob gun iGreen (dc/ac × total/free/
     * charging) — sumber lebih akurat daripada kolom konektor (status-nya
     * null). Fallback availabilityCounts() bila gun tidak ada.
     *
     * @return array{available: int, charging: int}
     */
    private function igreenGunCounts(IgreenPoint $point): array
    {
        $gun = is_array($point->raw_payload['igreen']['gun'] ?? null)
            ? $point->raw_payload['igreen']['gun'] : [];

        $available = (int) ($gun['dc_free'] ?? 0) + (int) ($gun['ac_free'] ?? 0);
        $charging = (int) ($gun['dc_charging'] ?? 0) + (int) ($gun['ac_charging'] ?? 0);

        if ($available === 0 && $charging === 0
            && ((int) ($gun['dc_total'] ?? 0) + (int) ($gun['ac_total'] ?? 0)) === 0) {
            return $this->availabilityCounts($point->konektor);
        }

        return ['available' => $available, 'charging' => $charging];
    }

    /**
     * Grup konektor iGreen DC atau bukan — dipakai memilih fee slot harga
     * (dc_kwh_idr vs ac_kwh_idr). Nama mengandung AC/Type (mis. "Type 2")
     * dianggap AC; sisanya (CCS2 dst.) DC — jaringan iGreen fokus DC.
     *
     * @param  list<array{nama: string, daya_kw: float|null, jumlah_konektor: int, type_charge: string|null}>  $rows
     */
    private function igreenGrupDc(array $rows): bool
    {
        foreach ($rows as $row) {
            if (preg_match('/\b(ac|type\s*-?\s*[12])\b/i', (string) $row['nama'])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tarif stasiun iGreen (provider-native): harga[] slot time-of-use —
     * harga_per_kwh dari slot aktif pertama (fee DC atau AC sesuai grup
     * konektor), breakdown menyimpan jadwal slot verbatim + jam operasional
     * agar pergeseran tarif per jam tetap bisa dibaca klien. Bentuk tarif
     * mengikuti pola Terra/E-Charge: harga_per_kwh + breakdown.service_fee.
     */
    private function tarifStasiunIgreen(IgreenPoint $point, bool $dc = true): ?array
    {
        $blob = is_array($point->raw_payload['igreen'] ?? null)
            ? $point->raw_payload['igreen'] : [];

        $slots = array_values(array_filter(
            (array) ($blob['harga'] ?? []),
            fn ($slot) => is_array($slot)
                && (is_numeric($slot['dc_kwh_idr'] ?? null) || is_numeric($slot['ac_kwh_idr'] ?? null))
        ));
        if ($slots === []) {
            return null;
        }

        $kunciKwh = $dc ? 'dc_kwh_idr' : 'ac_kwh_idr';
        $kunciServis = $dc ? 'dc_servis_idr' : 'ac_servis_idr';
        $slot = $slots[0];
        $kwh = is_numeric($slot[$kunciKwh] ?? null) ? (float) $slot[$kunciKwh] : (float) ($slot[$kunciKwh === 'dc_kwh_idr' ? 'ac_kwh_idr' : 'dc_kwh_idr']);

        $tarif = [
            'harga_per_kwh' => $kwh,
            'currency' => 'Rp',
        ];

        $breakdown = [
            'service_fee' => is_numeric($slot[$kunciServis] ?? null) ? (float) $slot[$kunciServis] : 0.0,
            'jadwal' => $slots,
        ];
        if (isset($blob['jam_operasional'])) {
            $breakdown['jam_operasional'] = $blob['jam_operasional'];
        }
        $tarif['breakdown'] = $breakdown;

        return $tarif;
    }

    /**
     * Replace child charger iGreen HANYA bila berubah — pola
     * replaceEchargeChargersIfChanged. Identik → nol penulisan (idempoten).
     *
     * @return array{0: int, 1: bool}
     */
    private function replaceIgreenChargersIfChanged(ChargingStation $canonical, IgreenPoint $point): array
    {
        $desired = $this->buildDesiredIgreenChargers($point);

        if ($this->buildExistingChargerSnapshot($canonical) == $desired) {
            return [count($desired), false];
        }

        $canonical->chargers()->delete();

        foreach ($desired as $row) {
            ChargingStationCharger::create(
                array_merge($row['charger'], ['station_id' => $canonical->id])
            );
        }

        return [count($desired), true];
    }

    /**
     * Charger box kanonik dari grup konektor iGreen + tarif provider-native
     * per box (fee DC/AC sesuai grup). Snapshot iGreen tidak punya daya per
     * plug (daya_kw null) — watt box null, pola E-Charge.
     *
     * @return list<array{charger: array<string, mixed>}>
     */
    private function buildDesiredIgreenChargers(IgreenPoint $point): array
    {
        $desired = [];

        foreach ($this->chargerGroups($point->konektor) as $row) {
            $dc = ! preg_match('/\b(ac|type\s*-?\s*[12])\b/i', (string) $row['nama']);
            $desired[] = [
                'charger' => [
                    'source_charger_id' => null,
                    'chargerbox_id' => null,
                    'type_charge' => $row['type_charge'],
                    'nama' => $row['nama'],
                    'watt' => $row['daya_kw'] !== null
                        ? rtrim(rtrim(number_format($row['daya_kw'], 1, '.', ''), '0'), '.').' kW'
                        : ($row['type_charge'] !== null ? (self::TYPE_CHARGE_WATT[$row['type_charge']] ?? null) : null),
                    'jumlah_charger' => 1,
                    'jumlah_konektor' => $row['jumlah_konektor'],
                    'icon' => null,
                    'gambar' => null,
                    'harga_pengisian' => null,
                    'harga_layanan' => null,
                    'tarif' => $this->tarifStasiunIgreen($point, $dc),
                ],
                'connectors' => [], // plug individual tidak di-tracking snapshot iGreen
            ];
        }

        return $desired;
    }

    /**
     * Charger box kanonik INVI — SATU box per charger fisik di blob
     * chargers[] (snapshot INVI punya daya & tarif per plug, beda dari
     * iGreen yang hanya punya grup). Watt dari daya_kw plug pertama; tarif
     * OCPI-style dari blob plug (harga_per_kwh ENERGY + biaya_admin FLAT).
     *
     * @return list<array{charger: array<string, mixed>}>
     */
    private function buildDesiredInviChargers(InviPoint $point): array
    {
        $desired = [];

        foreach ((array) ($point->raw_payload['invi']['chargers'] ?? []) as $charger) {
            if (! is_array($charger)) {
                continue;
            }

            $dayaKw = null;
            $tarif = null;
            foreach ((array) ($charger['konektor'] ?? []) as $kon) {
                if (! is_array($kon)) {
                    continue;
                }
                if ($dayaKw === null && is_numeric($kon['daya_kw'] ?? null)) {
                    $dayaKw = (float) $kon['daya_kw'];
                }
                if ($tarif === null && is_array($kon['tarif'] ?? null)) {
                    $tarif = $this->tarifPlugInvi($kon['tarif']);
                }
                if ($dayaKw !== null && $tarif !== null) {
                    break;
                }
            }

            $desired[] = [
                'charger' => [
                    'source_charger_id' => $charger['id'] ?? null,
                    'chargerbox_id' => null,
                    'type_charge' => $this->deriveCanonicalTypeFromPower($dayaKw),
                    'nama' => trim((string) ($charger['nama'] ?? '')) ?: null,
                    'watt' => $dayaKw !== null
                        ? rtrim(rtrim(number_format($dayaKw, 1, '.', ''), '0'), '.').' kW'
                        : null,
                    'jumlah_charger' => 1,
                    'jumlah_konektor' => count((array) ($charger['konektor'] ?? [])),
                    'icon' => null,
                    'gambar' => null,
                    'harga_pengisian' => null,
                    'harga_layanan' => null,
                    'tarif' => $tarif,
                ],
                'connectors' => [], // plug individual terangkum di jumlah_konektor box
            ];
        }

        return $desired;
    }

    /**
     * Tarif plug INVI (blob konektor[].tarif hasil fetch): harga_per_kwh
     * ENERGY + biaya_admin FLAT; breakdown menyimpan PPN & mata uang
     * verbatim. Bentuk tarif mengikuti pola Terra/E-Charge/iGreen:
     * harga_per_kwh + breakdown.
     */
    private function tarifPlugInvi(array $blob): ?array
    {
        $kwh = is_numeric($blob['harga_per_kwh'] ?? null) ? (float) $blob['harga_per_kwh'] : null;
        $admin = is_numeric($blob['biaya_admin'] ?? null) ? (float) $blob['biaya_admin'] : null;
        if ($kwh === null && $admin === null) {
            return null;
        }

        $tarif = [
            'harga_per_kwh' => $kwh,
            'currency' => is_string($blob['currency'] ?? null) ? $blob['currency'] : 'Rp',
        ];

        $breakdown = [
            'service_fee' => $admin ?? 0.0,
        ];
        if (is_numeric($blob['vat_energi_persen'] ?? null)) {
            $breakdown['vat_energi_persen'] = (float) $blob['vat_energi_persen'];
        }
        $tarif['breakdown'] = $breakdown;

        return $tarif;
    }

    /**
     * Replace child charger INVI HANYA bila berubah — pola
     * replaceIgreenChargersIfChanged. Identik → nol penulisan (idempoten).
     *
     * @return array{0: int, 1: bool}
     */
    private function replaceInviChargersIfChanged(ChargingStation $canonical, InviPoint $point): array
    {
        $desired = $this->buildDesiredInviChargers($point);

        if ($this->buildExistingChargerSnapshot($canonical) == $desired) {
            return [count($desired), false];
        }

        $canonical->chargers()->delete();

        foreach ($desired as $row) {
            ChargingStationCharger::create(
                array_merge($row['charger'], ['station_id' => $canonical->id])
            );
        }

        return [count($desired), true];
    }

    /**
     * Bangun data kanonik untuk satu titik INVI. Return null bila tidak
     * layak hydrate (nama kosong, tanpa konektor). Tarif dari plug pertama
     * yang punya harga; availability dari status konektor snapshot
     * (available/charging — lowercase OCPI, langsung cocok).
     */
    private function buildInviStationData(InviPoint $point): ?array
    {
        $namaLokasi = trim((string) $point->nama);
        if ($namaLokasi === '') {
            return null;
        }

        $rows = $this->chargerGroups($point->konektor);
        $totalKonektor = (int) array_sum(array_map(fn ($row) => $row['jumlah_konektor'], $rows));
        if ($totalKonektor === 0) {
            return null;
        }

        $primaryType = $this->resolvePrimaryTypeCharge(
            array_map(fn ($row) => $row['type_charge'], $rows)
        );

        $counts = $this->availabilityCounts($point->konektor);

        [$providerId, $providerName] = $this->resolveVoltronProvider($point->operator);

        return [
            'nama_lokasi' => $namaLokasi,
            'alamat' => $point->alamat,
            'latitude' => $point->latitude,
            'longitude' => $point->longitude,
            'kode_provinsi' => null,
            'provinsi' => $this->normalizeOcmRegion($point->provinsi),
            'kabupaten_kota' => $this->normalizeOcmRegion($point->kota),
            'kategori_tol' => null,
            'kategori_lokasi' => null,
            'toll_category' => $this->resolveTollCategory(null, $namaLokasi, $point->alamat),
            'location_category' => $this->resolveLocationCategory(null, $namaLokasi, $point->alamat),
            'type_charge' => $primaryType,
            'watt' => $primaryType !== null ? (self::TYPE_CHARGE_WATT[$primaryType] ?? null) : null,
            'total_charger' => count($rows),
            'total_konektor' => $totalKonektor,
            'nama_badan_usaha' => $point->operator,
            'provider_id' => $providerId,
            'provider_name' => $providerName,
            'harga_pengisian' => null,
            'harga_layanan' => null,
            'tarif' => $this->tarifStasiunInvi($point),
            'availability_level' => $this->computeAvailabilityLevel(
                $counts['available'], 0, $counts['charging'], $totalKonektor
            ),
            'available_count' => $counts['available'],
            'charging_count' => $counts['charging'],
            'finishing_count' => 0,
            'status_updated_at' => $point->diambil_pada,
            'country_code' => 'ID',
            'raw_payload' => $point->raw_payload ?? ['external_id' => $point->external_id],
        ];
    }

    /**
     * Tarif stasiun INVI (provider-native): harga_per_kwh dari plug pertama
     * yang punya harga ENERGY di blob chargers[]; breakdown menyimpan
     * biaya_admin (FLAT) + PPN verbatim.
     */
    private function tarifStasiunInvi(InviPoint $point): ?array
    {
        foreach ((array) ($point->raw_payload['invi']['chargers'] ?? []) as $charger) {
            foreach ((array) ($charger['konektor'] ?? []) as $kon) {
                if (! is_array($kon) || ! is_array($kon['tarif'] ?? null)) {
                    continue;
                }
                if (is_numeric($kon['tarif']['harga_per_kwh'] ?? null)) {
                    return $this->tarifPlugInvi($kon['tarif']);
                }
            }
        }

        return null;
    }

    /**
     * Tarif charger box Terra (provider-native): harga per kWh dari konektor
     * live pertama yang cocok (port_type + daya) di blob chargers[], diperkaya
     * breakdown price-details milik device yang sama (harga keyed by
     * device_id) — fallback breakdown pertama yang punya service_fee.
     */
    private function tarifChargerTerra(array $row, array $blob, array $hargaPerDevice): ?array
    {
        $konektorCocok = null;
        $deviceId = null;
        foreach ((array) ($blob['chargers'] ?? []) as $charger) {
            foreach ((array) ($charger['connectors'] ?? []) as $kon) {
                if (! is_array($kon)) {
                    continue;
                }
                if ($this->konektorTerraCocok($kon, $row)) {
                    $konektorCocok = $kon;
                    $deviceId = $charger['device_id'] ?? null;

                    break 2;
                }
            }
        }

        if ($konektorCocok === null || ! is_numeric($konektorCocok['price'] ?? null)) {
            return null;
        }

        $tarif = [
            'harga_per_kwh' => (float) $konektorCocok['price'],
            'per_unit' => $konektorCocok['per_unit'] ?? null,
            'calculate_on' => $konektorCocok['calculate_on'] ?? null,
            'currency' => $konektorCocok['currency'] ?? 'Rp',
        ];

        $breakdown = $hargaPerDevice[$deviceId] ?? null;
        if (! is_array($breakdown) || ! isset($breakdown['service_fee'])) {
            // Fallback: harga-keys tidak persis = device_id set — pakai
            // breakdown pertama yang punya service_fee.
            $breakdown = null;
            foreach ($hargaPerDevice as $kandidat) {
                if (is_array($kandidat) && isset($kandidat['service_fee'])) {
                    $breakdown = $kandidat;

                    break;
                }
            }
        }

        if ($breakdown !== null) {
            $tarif['breakdown'] = $breakdown;
        }

        return $tarif;
    }

    /**
     * Cocokkan konektor blob chargers[] dengan baris chargerGroups.
     * Nama port dinormalisasi (buang non-alfanumerik + lowercase →
     * 'CCS 2' == 'CCS2') dan daya dibandingkan numerik dengan toleransi
     * 0.05 kW ('22.50' == 22.5) — agar format rapuh tidak membuat tarif
     * null diam-diam. Daya non-numerik hanya cocok bila keduanya non-numerik.
     */
    private function konektorTerraCocok(array $kon, array $row): bool
    {
        $port = preg_replace('/[^a-z0-9]/', '', strtolower(trim((string) ($kon['port_type'] ?? ''))));
        $nama = preg_replace('/[^a-z0-9]/', '', strtolower(trim((string) ($row['nama'] ?? ''))));
        if ($port === '' || $port !== $nama) {
            return false;
        }

        $daya = is_numeric($kon['max_power'] ?? null) ? (float) $kon['max_power'] : null;
        $dayaKw = is_numeric($row['daya_kw'] ?? null) ? (float) $row['daya_kw'] : null;

        if ($daya !== null && $dayaKw !== null) {
            return abs($daya - $dayaKw) < 0.05;
        }

        return $daya === null && $dayaKw === null;
    }

    /**
     * Pilih type_charge "primary" untuk stasiun: tier tertinggi yang tersedia
     * lintas instalasi (agar filter kecepatan & pin map tetap relevan).
     */
    private function resolvePrimaryTypeCharge(array $types): ?string
    {
        $best = null;
        $bestTier = 0;
        foreach (array_unique(array_filter($types)) as $type) {
            $tier = self::TYPE_CHARGE_TIER[$type] ?? 0;
            if ($tier > $bestTier) {
                $bestTier = $tier;
                $best = $type;
            }
        }

        return $best;
    }

    /**
     * Resolve provider: guess via ScrapeDedupService dengan cek GABUNGAN
     * nama_badan_usaha + nama_lokasi. Banyak stasiun ESDM punya nama legal
     * panjang di badan_usaha tapi nama singkat provider di nama_lokasi
     * (mis. badan="...", nama_lokasi="Astra Otopower" → provider "Astra").
     *
     * Strategi: guess dgn badan_usaha; bila no-match, coba guess dgn
     * gabungan "badan_usaha + nama_lokasi" utk catch provider di nama_lokasi.
     * Alias khusus ESDM: nama legal PLN tidak memuat token "PLN".
     *
     * @return array{0: string|null, 1: string|null} [provider_id, provider_name]
     */
    private function resolveProvider(?string $namaBadanUsaha, ScrapeDedupService $guesser, ?Provider $plnProvider, ?string $namaLokasi = null): array
    {
        $name = trim((string) $namaBadanUsaha);
        if ($name === '') {
            return [null, null];
        }

        if ($plnProvider !== null && (
            str_contains(strtoupper($name), 'LISTRIK NEGARA')
            || str_contains(strtoupper($name), ' PLN')
            || str_starts_with(strtoupper($name), 'PLN')
        )) {
            return [$plnProvider->id, $plnProvider->name];
        }

        // Coba badan_usaha dulu
        $provider = $guesser->guessProvider($name);
        if ($provider !== null) {
            return [$provider->id, $provider->name];
        }

        // No-match di badan_usaha → cek nama_lokasi secara terpisah.
        // Penting utk provider generik (Astra, Mall, Hotel) yg match-nya
        // starts-with: nama_lokasi "Astra Otopower" match "Astra", tapi
        // gabungan "ARDENDI JAYA SENTOSA Astra Otopower" tidak (tidak mulai dgn Astra).
        if ($namaLokasi !== null && trim($namaLokasi) !== '') {
            $provider = $guesser->guessProvider(trim($namaLokasi));
            if ($provider !== null) {
                return [$provider->id, $provider->name];
            }
            // Terakhir: coba gabungan utk non-generik (token match di mana saja).
            $combined = $name.' '.$namaLokasi;
            $provider = $guesser->guessProvider($combined);
            if ($provider !== null) {
                return [$provider->id, $provider->name];
            }
        }

        // Tanpa match → provider_id null, provider_name mentah tetap disimpan
        // (doc kelas: fallback nama_badan_usaha raw; paritas resolveOcmProvider).
        return [null, $name];
    }

    /** Gabungkan nilai string unik (non-null/non-kosong) dengan " / ". */
    private function joinDistinctRaw(array $values): ?string
    {
        $clean = array_values(array_unique(array_filter(
            $values,
            fn ($v) => $v !== null && trim((string) $v) !== ''
        )));
        if ($clean === []) {
            return null;
        }

        return implode(' / ', $clean);
    }

    private function resolveTollCategory(?string $rawToll, string $namaLokasi = '', ?string $alamat = null): ?string
    {
        if ($rawToll !== null && trim($rawToll) !== '') {
            $upper = strtoupper(trim($rawToll));
            if ($upper === 'TOL' || str_contains($upper, 'TOL')) {
                return 'TOLL';
            }
            if ($upper === 'NON TOL' || str_contains($upper, 'NON')) {
                return 'NON_TOLL';
            }
        }
        $combined = strtoupper($namaLokasi . ' ' . ($alamat ?? ''));
        if (str_contains($combined, 'REST AREA') || str_contains($combined, ' TOL')) {
            return 'TOLL';
        }
        return 'NON_TOLL';
    }

    private function resolveLocationCategory(?string $rawCategory, string $namaLokasi = '', ?string $alamat = null): ?string
    {
        $raw = strtoupper(trim((string) $rawCategory));
        if (str_contains($raw, 'REST AREA')) return 'REST_AREA';
        if (str_contains($raw, 'MALL') || str_contains($raw, 'SUPERMARKET') || str_contains($raw, 'PASAR')) return 'SHOPPING_MALL';
        if (str_contains($raw, 'HOTEL')) return 'HOTEL';
        if (str_contains($raw, 'PLN')) return 'PLN_OFFICE';
        if (str_contains($raw, 'SPBU') || str_contains($raw, 'PERTAMINA')) return 'GAS_STATION';
        if (str_contains($raw, 'BISNIS') || str_contains($raw, 'RUKO') || str_contains($raw, 'SWASTA') || str_contains($raw, 'SHOWROOM')) return 'COMMERCIAL';
        if (str_contains($raw, 'PEMERINTAH') || str_contains($raw, 'BANDARA') || str_contains($raw, 'STASIUN') || str_contains($raw, 'PELABUHAN') || str_contains($raw, 'TERMINAL') || str_contains($raw, 'HOSPITAL') || str_contains($raw, 'RUMAH SAKIT')) return 'PUBLIC_FACILITY';
        if (str_contains($raw, 'APARTEMEN') || str_contains($raw, 'PERUMAHAN')) return 'RESIDENTIAL';

        $combined = strtoupper($namaLokasi . ' ' . ($alamat ?? ''));
        if (str_contains($combined, 'REST AREA')) return 'REST_AREA';
        if (str_contains($combined, 'MALL') || str_contains($combined, 'PLAZA') || str_contains($combined, 'CITY')) return 'SHOPPING_MALL';
        if (str_contains($combined, 'HOTEL') || str_contains($combined, 'RESORT')) return 'HOTEL';
        if (str_contains($combined, 'PLN')) return 'PLN_OFFICE';
        if (str_contains($combined, 'SPBU') || str_contains($combined, 'PERTAMINA') || str_contains($combined, 'SHELL')) return 'GAS_STATION';

        return null;
    }
}
