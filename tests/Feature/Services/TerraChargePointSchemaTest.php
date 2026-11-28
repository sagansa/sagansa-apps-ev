<?php

namespace Tests\Feature\Services;

use App\Models\ChargingStation;
use App\Models\ChargingStationCharger;
use App\Models\TerraChargePoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TerraChargePointSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_terra_charge_points_ada_dgn_kolom_lengkap(): void
    {
        $this->assertTrue(Schema::connection('ev')->hasTable('terra_charge_points'));

        foreach (['external_id', 'nama', 'alamat', 'kota', 'provinsi', 'latitude',
                  'longitude', 'operator', 'status', 'jumlah_poin', 'konektor',
                  'raw_payload', 'diambil_pada'] as $kolom) {
            $this->assertTrue(
                Schema::connection('ev')->hasColumn('terra_charge_points', $kolom),
                "kolom hilang: {$kolom}"
            );
        }
    }

    public function test_external_id_string_dan_unique(): void
    {
        TerraChargePoint::create(['external_id' => 'terra-charge-21', 'nama' => 'X']);
        TerraChargePoint::create(['external_id' => 'terra-charge-22', 'nama' => 'Y']);

        $this->assertSame(2, TerraChargePoint::count());
        $this->assertSame('terra-charge-21', TerraChargePoint::first()->external_id);
    }

    public function test_kolom_tarif_json_nullable_di_station_dan_charger(): void
    {
        $this->assertTrue(Schema::hasColumn('charging_stations', 'tarif'));
        $this->assertTrue(Schema::hasColumn('charging_station_chargers', 'tarif'));

        $station = ChargingStation::create([
            'nama_lokasi' => 'Uji Tarif', 'source' => 'terra_charge',
            'source_station_id' => 'terra-charge-1', 'country_code' => 'ID',
            'tarif' => ['price_per_unit_ac' => 2475.0, 'currency' => 'Rp'],
        ]);
        $this->assertEquals(2475.0, $station->tarif['price_per_unit_ac']);

        $station2 = ChargingStation::create([
            'nama_lokasi' => 'Tanpa Tarif', 'source' => 'voltron',
            'source_station_id' => '9', 'country_code' => 'ID',
        ]);
        $this->assertNull($station2->tarif);

        $this->assertTrue(
            Schema::hasColumn('charging_station_chargers', 'tarif'),
            'charger juga butuh tarif'
        );
        $charger = ChargingStationCharger::create([
            'station_id' => $station->id, 'nama' => 'TYPE2',
            'tarif' => ['harga_per_kwh' => 2475.0],
        ]);
        $this->assertEquals(2475.0, $charger->tarif['harga_per_kwh']);
    }
}
