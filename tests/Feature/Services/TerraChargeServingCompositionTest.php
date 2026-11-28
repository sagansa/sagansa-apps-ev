<?php

namespace Tests\Feature\Services;

use App\Http\Resources\SpkluLocationResource;
use App\Models\ChargingStation;
use App\Support\SpkluServing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class TerraChargeServingCompositionTest extends TestCase
{
    use RefreshDatabase;

    private function station(string $source, string $nama, array $overrides = []): ChargingStation
    {
        return ChargingStation::create(array_merge([
            'source' => $source,
            'source_station_id' => uniqid(),
            'nama_lokasi' => $nama,
            'latitude' => -6.2,
            'longitude' => 106.8,
            'availability_level' => 'unknown',
        ], $overrides));
    }

    public function test_slice_terra_charge_dari_master_tersembunyi(): void
    {
        $this->station('pln', '(TERRA CHARGE) ABC');
        $this->station('pln', '(VOLTRON) Suvarna Golf Club');
        $plnLain = $this->station('pln', 'SPKLU PLN UID Jakarta');

        $baris = SpkluServing::baseQuery()->get();

        $this->assertFalse($baris->pluck('nama_lokasi')->contains('(TERRA CHARGE) ABC'));
        $this->assertFalse($baris->pluck('nama_lokasi')->contains('(VOLTRON) Suvarna Golf Club'));
        $this->assertTrue($baris->pluck('id')->contains($plnLain->id));
    }

    public function test_station_terra_charge_tampil(): void
    {
        $terra = $this->station('terra_charge', 'Terra Pondok Indah', [
            'source_station_id' => 'terra-charge-21',
            'tarif' => ['price_per_unit_ac' => 2475.0, 'currency' => 'Rp'],
        ]);

        $baris = SpkluServing::baseQuery()->get();
        $this->assertTrue($baris->pluck('id')->contains($terra->id));

        $payload = (new SpkluLocationResource($terra->fresh()))->toArray(Request::create('/'));
        $this->assertArrayHasKey('tarif', $payload);
        $this->assertEquals(2475.0, $payload['tarif']['price_per_unit_ac']);
    }

    public function test_station_terra_charge_tanpa_koordinat_disaring(): void
    {
        $this->station('terra_charge', 'Terra Tanpa Koordinat', [
            'source_station_id' => 'terra-charge-99',
            'latitude' => null,
            'longitude' => null,
        ]);

        $this->assertSame(0, SpkluServing::baseQuery()->count());
    }

    public function test_voltron_dan_pln_tarif_null(): void
    {
        $pln = $this->station('pln', 'SPKLU PLN UID Jakarta');
        $voltron = $this->station('voltron', 'Voltron Station', ['source_station_id' => 500138]);

        foreach ([$pln, $voltron] as $station) {
            $payload = (new SpkluLocationResource($station->fresh()))->toArray(Request::create('/'));
            $this->assertNull($payload['tarif']);
        }
    }

    public function test_marker_count_sama_dengan_baris_tersaji(): void
    {
        $this->station('pln', '(TERRA CHARGE) ABC');
        $this->station('pln', 'SPKLU PLN UID Jakarta');
        $this->station('terra_charge', 'Terra Station', ['source_station_id' => 'terra-charge-1']);

        $markers = SpkluServing::computeSyncMarkers();

        $this->assertSame(2, $markers['count']);
        $this->assertSame(SpkluServing::baseQuery()->count(), $markers['count']);
    }
}
