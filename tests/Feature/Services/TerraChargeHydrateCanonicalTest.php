<?php

namespace Tests\Feature\Services;

use App\Models\ChargingStation;
use App\Models\ChargingStationCharger;
use App\Models\Provider;
use App\Models\TerraChargePoint;
use App\Services\CanonicalStationHydrateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TerraChargeHydrateCanonicalTest extends TestCase
{
    use RefreshDatabase;

    private function seedTitik(string $externalId, array $overrides = []): TerraChargePoint
    {
        return TerraChargePoint::create(array_merge([
            'external_id' => $externalId,
            'nama' => 'PT. Asuransi Central Asia - Pondok Indah',
            'alamat' => 'ACA KIA SUZUKI Pondok Indah Jl. TB Simatupang Kav. 3B',
            'kota' => 'South Jakarta',
            'provinsi' => 'Jakarta',
            'latitude' => -6.2900404,
            'longitude' => 106.7811424,
            'operator' => 'Terra Charge',
            'status' => null,
            'jumlah_poin' => 1,
            'konektor' => [
                ['nama' => 'TYPE2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'Available'],
            ],
            'raw_payload' => [
                'external_id' => $externalId,
                'terra_charge' => [
                    'chargers' => [],
                    'harga' => [],
                    'harga_stasiun' => [
                        'price_per_unit_ac' => 2475.0,
                        'price_per_unit_dc' => 2475.0,
                        'price_per_unit_electricity' => 1460.0,
                        'currency' => 'Rp',
                    ],
                ],
            ],
            'diambil_pada' => '2026-11-28T23:30:00Z',
        ], $overrides));
    }

    public function test_hydrate_membuat_station_baru(): void
    {
        $this->seedTitik('terra-charge-21');

        $stats = app(CanonicalStationHydrateService::class)->hydrateFromTerraCharge();

        $this->assertSame(1, $stats['created']);
        $this->assertSame(0, $stats['pruned']);

        $station = ChargingStation::query()
            ->where('source', 'terra_charge')->where('source_station_id', 'terra-charge-21')->first();

        $this->assertNotNull($station);
        $this->assertSame('PT. Asuransi Central Asia - Pondok Indah', $station->nama_lokasi);
        $this->assertSame('South Jakarta', $station->kabupaten_kota);
        $this->assertSame('Jakarta', $station->provinsi);
        $this->assertNull($station->kode_provinsi);
        $this->assertSame('ID', $station->country_code);
        $this->assertSame('Medium Charging', $station->type_charge);
        $this->assertSame('available', $station->availability_level);
        $this->assertSame(1, $station->available_count);
        $this->assertSame(0, $station->charging_count);
        $this->assertSame(0, $station->finishing_count);
        $this->assertSame('2026-11-28 23:30:00', $station->status_updated_at->format('Y-m-d H:i:s'));
    }

    public function test_hydrate_idempoten_unchanged(): void
    {
        $service = app(CanonicalStationHydrateService::class);
        $this->seedTitik('terra-charge-21');
        $service->hydrateFromTerraCharge();

        $stats = $service->hydrateFromTerraCharge();

        $this->assertSame(0, $stats['updated']);
        $this->assertSame(1, $stats['unchanged']);
        $this->assertSame(0, $stats['chargers']);
    }

    public function test_hydrate_update_bila_titik_berubah(): void
    {
        $service = app(CanonicalStationHydrateService::class);
        $point = $this->seedTitik('terra-charge-21');
        $service->hydrateFromTerraCharge();

        ChargingStation::where('source_station_id', 'terra-charge-21')
            ->update(['updated_at' => now()->subSeconds(2)]);

        $point->update([
            'nama' => 'Nama Baru Terra',
            'jumlah_poin' => 3,
        ]);

        $stats = $service->hydrateFromTerraCharge();

        $this->assertSame(1, $stats['updated']);
        $station = ChargingStation::where('source_station_id', 'terra-charge-21')->first();
        $this->assertSame('Nama Baru Terra', $station->nama_lokasi);
    }

    public function test_hydrate_prune_stale(): void
    {
        $service = app(CanonicalStationHydrateService::class);
        $point = $this->seedTitik('terra-charge-22');
        $service->hydrateFromTerraCharge();

        $point->delete();
        $stats = $service->hydrateFromTerraCharge();

        $this->assertSame(1, $stats['pruned']);
        $this->assertNull(ChargingStation::where('source_station_id', 'terra-charge-22')->first());
    }

    public function test_tier_daya_dan_watt(): void
    {
        $this->seedTitik('terra-charge-23', [
            'konektor' => [
                ['nama' => 'TYPE2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'Available'],
                ['nama' => 'CCS2', 'daya_kw' => 60.0, 'jumlah' => 1, 'status' => 'Available'],
            ],
        ]);

        app(CanonicalStationHydrateService::class)->hydrateFromTerraCharge();

        $station = ChargingStation::where('source_station_id', 'terra-charge-23')->first();
        $this->assertSame('Ultra Fast Charging', $station->type_charge);
        $this->assertSame('>50 kW DC', $station->watt);

        $charger = ChargingStationCharger::where('station_id', $station->id)
            ->where('nama', 'TYPE2')->first();
        $this->assertSame('Medium Charging', $charger->type_charge);
    }

    public function test_availability_dari_konektor(): void
    {
        $this->seedTitik('terra-charge-24', [
            'konektor' => [
                ['nama' => 'TYPE2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'Available'],
                ['nama' => 'CCS2', 'daya_kw' => 60.0, 'jumlah' => 2, 'status' => 'Charging'],
            ],
        ]);

        app(CanonicalStationHydrateService::class)->hydrateFromTerraCharge();

        $station = ChargingStation::where('source_station_id', 'terra-charge-24')->first();
        $this->assertSame(1, $station->available_count);
        $this->assertSame(2, $station->charging_count);
        $this->assertSame(0, $station->finishing_count);
        $this->assertSame('available', $station->availability_level);
        $this->assertSame('2026-11-28 23:30:00', $station->status_updated_at->format('Y-m-d H:i:s'));
    }

    public function test_tarif_station_dari_harga_stasiun(): void
    {
        $this->seedTitik('terra-charge-25');

        app(CanonicalStationHydrateService::class)->hydrateFromTerraCharge();

        $station = ChargingStation::where('source_station_id', 'terra-charge-25')->first();
        $this->assertEquals([
            'price_per_unit_ac' => 2475.0,
            'price_per_unit_dc' => 2475.0,
            'price_per_unit_electricity' => 1460.0,
            'currency' => 'Rp',
        ], $station->tarif);
    }

    public function test_tarif_station_null_bila_tidak_ada(): void
    {
        $this->seedTitik('terra-charge-26', [
            'raw_payload' => ['external_id' => 'terra-charge-26', 'terra_charge' => ['chargers' => [], 'harga' => []]],
        ]);

        app(CanonicalStationHydrateService::class)->hydrateFromTerraCharge();

        $station = ChargingStation::where('source_station_id', 'terra-charge-26')->first();
        $this->assertNull($station->tarif);
    }

    public function test_tarif_charger_dari_konektor_live(): void
    {
        $this->seedTitik('terra-charge-27', [
            'konektor' => [
                ['nama' => 'TYPE2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'Available'],
            ],
            'raw_payload' => [
                'external_id' => 'terra-charge-27',
                'terra_charge' => [
                    'chargers' => [
                        [
                            'connectors' => [
                                [
                                    'port_type' => 'TYPE2',
                                    'max_power' => '22',
                                    'price' => 2475.0,
                                    'per_unit' => 1000,
                                    'calculate_on' => 'Energy',
                                    'currency' => 'Rp',
                                ],
                            ],
                        ],
                    ],
                    'harga' => [
                        ['service_fee' => 500.0, 'tax' => 11.0],
                    ],
                    'harga_stasiun' => null,
                ],
            ],
        ]);

        app(CanonicalStationHydrateService::class)->hydrateFromTerraCharge();

        $station = ChargingStation::where('source_station_id', 'terra-charge-27')->first();
        $charger = ChargingStationCharger::where('station_id', $station->id)->where('nama', 'TYPE2')->first();

        $this->assertEquals(2475.0, $charger->tarif['harga_per_kwh']);
        $this->assertSame('Rp', $charger->tarif['currency']);
        $this->assertSame(1000, $charger->tarif['per_unit']);
        $this->assertSame('Energy', $charger->tarif['calculate_on']);
        $this->assertArrayHasKey('breakdown', $charger->tarif);
    }

    public function test_provider_auto_create(): void
    {
        $this->seedTitik('terra-charge-28');

        app(CanonicalStationHydrateService::class)->hydrateFromTerraCharge();

        $station = ChargingStation::where('source_station_id', 'terra-charge-28')->first();
        $this->assertSame('Terra Charge', $station->provider_name);
        $this->assertNotNull(Provider::where('name', 'Terra Charge')->first());
    }

    public function test_tarif_breakdown_per_device_tidak_tercampur(): void
    {
        // Dua charger box masing-masing cocok dgn blob chargers[] device
        // berbeda; harga keyed by device_id → breakdown tiap box harus milik
        // device-nya sendiri (bukan breakdown "pertama yang ada service_fee").
        $this->seedTitik('terra-charge-29', [
            'konektor' => [
                ['nama' => 'TYPE2', 'daya_kw' => 22.5, 'jumlah' => 1, 'status' => 'Available'],
                ['nama' => 'CCS2', 'daya_kw' => 60.0, 'jumlah' => 1, 'status' => 'Available'],
            ],
            'raw_payload' => [
                'external_id' => 'terra-charge-29',
                'terra_charge' => [
                    'chargers' => [
                        [
                            'device_id' => 'DEV-A',
                            'connectors' => [
                                [
                                    'port_type' => 'TYPE 2',
                                    'max_power' => '22.50',
                                    'price' => 2475.0,
                                    'per_unit' => 1000,
                                    'calculate_on' => 'Energy',
                                    'currency' => 'Rp',
                                ],
                            ],
                        ],
                        [
                            'device_id' => 'DEV-B',
                            'connectors' => [
                                [
                                    'port_type' => 'CCS 2',
                                    'max_power' => '60.00',
                                    'price' => 2775.0,
                                    'per_unit' => 1000,
                                    'calculate_on' => 'Energy',
                                    'currency' => 'Rp',
                                ],
                            ],
                        ],
                    ],
                    'harga' => [
                        'DEV-A' => ['service_fee' => 1000, 'tax' => 11.0],
                        'DEV-B' => ['service_fee' => 55500, 'tax' => 11.0],
                    ],
                ],
            ],
        ]);

        app(CanonicalStationHydrateService::class)->hydrateFromTerraCharge();

        $station = ChargingStation::where('source_station_id', 'terra-charge-29')->first();
        $this->assertNotNull($station);

        $tarifA = ChargingStationCharger::where('station_id', $station->id)
            ->where('nama', 'TYPE2')->first()->tarif;
        $this->assertEquals(2475.0, $tarifA['harga_per_kwh']);
        $this->assertSame(1000, $tarifA['breakdown']['service_fee']);

        $tarifB = ChargingStationCharger::where('station_id', $station->id)
            ->where('nama', 'CCS2')->first()->tarif;
        $this->assertEquals(2775.0, $tarifB['harga_per_kwh']);
        $this->assertSame(55500, $tarifB['breakdown']['service_fee']);
    }

    public function test_prune_dilewati_bila_semua_titik_diskip(): void
    {
        // Semua titik snapshot di-skip (nama kosong) → tidak ada titik aktif:
        // guard prune wipe-all harus menahan diri, station lama tetap ada.
        ChargingStation::create([
            'source' => 'terra_charge',
            'source_station_id' => 'terra-charge-lama',
            'nama_lokasi' => 'Terra Titik Lama',
        ]);

        $this->seedTitik('terra-charge-30', ['nama' => '']);

        $stats = app(CanonicalStationHydrateService::class)->hydrateFromTerraCharge();

        $this->assertSame(1, $stats['processed']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertSame(0, $stats['pruned']);
        $this->assertNotNull(
            ChargingStation::where('source_station_id', 'terra-charge-lama')->first()
        );
    }
}
