<?php

namespace Tests\Feature\Services;

use App\Models\ChargingStation;
use App\Models\Provider;
use App\Services\CanonicalStationHydrateService;
use App\Services\ProviderSnapshotSyncService;
use App\Support\SpkluServing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Hydration jalur generik provider_points (spec 2026-12-04) — HVT
 * pengguna pertama. Koreografi sama dengan hydrateFromVoltron; beda:
 * satu metode untuk semua source, provider di-resolve lewat ProviderAlias
 * (operator snapshot HVT 'GaadinEV (HighVolt Technology)' → 'HVT
 * Charging' yang sudah ada), external_id string hex.
 */
class ProviderSnapshotHydrateTest extends TestCase
{
    use RefreshDatabase;

    private const KONEKTOR = [['nama' => 'CCS2', 'daya_kw' => 30.0, 'jumlah' => 2, 'status' => 'Available']];

    protected function setUp(): void
    {
        parent::setUp();
        // Paritas production: "HVT Charging" sudah ada (id 18 era CSV master).
        Provider::query()->create(['name' => 'HVT Charging', 'status' => 1]);
    }

    /** Seed staging via jalur import lalu hydrate satu perintah. */
    private function importTitik(array $titik): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'hvt'])
            ->import(['metadata' => [], 'points' => $titik]);
    }

    private function titik(array $overrides = []): array
    {
        return array_merge([
            'external_id' => '6aa0e27991f76d6be865a57a',
            'nama' => 'SPKLU HVT Uji Hydrate', 'lat' => -6.2, 'lng' => 106.8,
            'alamat' => 'Jl. Uji No. 1', 'kota' => 'Jakarta Selatan',
            'provinsi' => 'DKI Jakarta',
            'operator' => 'GaadinEV (HighVolt Technology)',
            'status' => 'Available', 'jumlah_poin' => 2,
            'konektor' => self::KONEKTOR,
        ], $overrides);
    }

    private function hydrate(): array
    {
        return app(CanonicalStationHydrateService::class)
            ->hydrateFromProviderSnapshot('hvt');
    }

    public function test_hydrate_created_dan_provider_resmi_dari_alias(): void
    {
        $this->importTitik([$this->titik()]);

        $stats = $this->hydrate();

        $this->assertSame(['processed' => 1, 'created' => 1, 'updated' => 0,
            'unchanged' => 0, 'skipped' => 0, 'chargers' => 1, 'pruned' => 0],
            $stats);

        $station = ChargingStation::query()->where('source', 'hvt')->first();
        $provider = Provider::query()->where('name', 'HVT Charging')->first();

        $this->assertNotNull($station);
        // Alias migrasi memetakan operator snapshot → nama resmi; provider
        // existing terpakai, auto-create TIDAK terpicu.
        $this->assertSame($provider->id, $station->provider_id);
        $this->assertSame('HVT Charging', $station->provider_name);
        $this->assertSame('HVT Charging', $station->nama_badan_usaha);
        $this->assertSame(1, Provider::count());
        // external_id hex tersimpan verbatim di source_station_id.
        $this->assertSame('6aa0e27991f76d6be865a57a', $station->source_station_id);
    }

    public function test_hydrate_kedua_idempoten_unchanged(): void
    {
        $this->importTitik([$this->titik()]);
        $this->hydrate();

        $stats = $this->hydrate();
        $this->assertSame(0, $stats['created']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(1, $stats['unchanged']);
        $this->assertSame(0, $stats['chargers']); // charger identik → nol tulis
    }

    public function test_tier_dari_label_tipe_snapshot_bila_tanpa_daya(): void
    {
        // REVISI 2026-12-07 (perbaikan "tanpa-id"): snapshot E-Charge/iGreen
        // memuat label `tipe` dari klasifikasi API — dipakai saat daya null.
        $this->importTitik([$this->titik([
            'konektor' => [['nama' => 'CCS2', 'daya_kw' => null, 'jumlah' => 2,
                            'status' => 'Available', 'tipe' => 'Medium Charging']],
        ])]);
        $this->hydrate();

        $this->assertSame('Medium Charging',
            ChargingStation::where('source', 'hvt')->first()->type_charge);
    }

    public function test_tier_dari_kelas_nama_konektor_bila_tanpa_daya_dan_tipe(): void
    {
        // Terra/PLN Mobile: konektor CCS2 tanpa daya & tanpa tipe → kelas
        // konservatif DC 'Fast Charging' (25–50 kW DC), bukan tanpa-id lagi.
        $this->importTitik([$this->titik([
            'konektor' => [['nama' => 'CCS2', 'daya_kw' => null, 'jumlah' => 2,
                            'status' => 'Available']],
        ])]);
        $this->hydrate();

        $this->assertSame('Fast Charging',
            ChargingStation::where('source', 'hvt')->first()->type_charge);
    }

    public function test_tier_ac_type2_tanpa_daya_masuk_medium(): void
    {
        $this->importTitik([$this->titik([
            'konektor' => [['nama' => 'Type 2', 'daya_kw' => null, 'jumlah' => 1,
                            'status' => null]],
        ])]);
        $this->hydrate();

        $this->assertSame('Medium Charging',
            ChargingStation::where('source', 'hvt')->first()->type_charge);
    }

    public function test_daya_aktual_menang_atas_label_tipe(): void
    {
        // Daya lebih presisi: CCS2 120 kW + tipe 'Fast Charging' → Ultra.
        $this->importTitik([$this->titik([
            'konektor' => [['nama' => 'CCS2', 'daya_kw' => 120, 'jumlah' => 1,
                            'status' => 'Available', 'tipe' => 'Fast Charging']],
        ])]);
        $this->hydrate();

        $this->assertSame('Ultra Fast Charging',
            ChargingStation::where('source', 'hvt')->first()->type_charge);
    }

    public function test_prune_titik_yang_hilang_dari_snapshot(): void
    {
        $this->importTitik([
            $this->titik(),
            $this->titik(['external_id' => 'bbbb00000000000000000002', 'nama' => 'HVT Kedua']),
        ]);
        $this->hydrate();

        // Titik kedua hilang dari snapshot berikutnya.
        app(ProviderSnapshotSyncService::class, ['source' => 'hvt'])
            ->import(['metadata' => [], 'points' => [$this->titik()]]);
        $stats = $this->hydrate();

        $this->assertSame(1, $stats['pruned']);
        $this->assertSame(1, ChargingStation::where('source', 'hvt')->count());
    }

    public function test_semua_titik_di_skip_tidak_menghapus_canonical(): void
    {
        $this->importTitik([$this->titik()]);
        $this->hydrate();
        $this->assertSame(1, ChargingStation::where('source', 'hvt')->count());

        // Snapshot jelek: titik yang sama tanpa konektor valid → hydrate
        // skip semua; guard "semua skip" menjaga canonical tidak ter-prune.
        app(ProviderSnapshotSyncService::class, ['source' => 'hvt'])
            ->import(['metadata' => [], 'points' => [
                $this->titik(['konektor' => [], 'jumlah_poin' => 0]),
            ]]);
        $stats = $this->hydrate();

        $this->assertSame(1, $stats['processed']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertSame(0, $stats['pruned']);
        $this->assertSame(1, ChargingStation::where('source', 'hvt')->count());
    }

    public function test_replace_charger_saat_konektor_berubah(): void
    {
        $this->importTitik([$this->titik()]);
        $this->hydrate();

        // Snapshot berikutnya: daya naik 30 → 60 kW.
        app(ProviderSnapshotSyncService::class, ['source' => 'hvt'])
            ->import(['metadata' => [], 'points' => [$this->titik([
                'konektor' => [['nama' => 'CCS2', 'daya_kw' => 60.0, 'jumlah' => 2, 'status' => 'Available']],
            ])]]);
        $stats = $this->hydrate();

        $this->assertSame(1, $stats['chargers']);
        $station = ChargingStation::query()->where('source', 'hvt')->first();
        $this->assertSame('60 kW', $station->chargers()->first()->watt);
    }

    public function test_serving_menyertakan_sumber_hvt(): void
    {
        $this->importTitik([$this->titik()]);
        $this->hydrate();

        $this->assertContains('hvt', CanonicalStationHydrateService::SOURCES_FETCH);

        $sumber = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('hvt', $sumber);
    }
}
