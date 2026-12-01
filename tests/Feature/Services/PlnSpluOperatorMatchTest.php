<?php

namespace Tests\Feature\Services;

use App\Models\ChargingStation;
use App\Models\PlnSpluOperatorMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlnSpluOperatorMatchTest extends TestCase
{
    use RefreshDatabase;

    private function stasiun(string $source, string $sid, string $nama, float $lat = -6.2, ?string $operator = null): ChargingStation
    {
        return ChargingStation::create([
            'source' => $source, 'source_station_id' => $sid, 'nama_lokasi' => $nama,
            'latitude' => $lat, 'longitude' => 106.8, 'country_code' => 'ID',
            'nama_badan_usaha' => $operator, 'provider_name' => $operator,
        ]);
    }

    public function test_match_hvt_dalam_radius_dan_nama_mirip(): void
    {
        $this->stasiun('voltron', 'v1', 'HVT Sudirman Plaza', -6.2, 'HVT');
        $this->stasiun('pln_splu', '55501', 'HVT Sudirman Plaza 2', -6.2001); // ~11 m

        $stats = app(\App\Services\PlnSpluOperatorMatchService::class)->match();

        $this->assertSame(1, $stats['matched']);
        $this->assertTrue(PlnSpluOperatorMatch::where('pln_splu_external_id', '55501')->exists());
    }

    public function test_tidak_match_bila_jarak_jauh(): void
    {
        $this->stasiun('voltron', 'v1', 'HVT Jauh Sekali', -7.0, 'HVT');
        $this->stasiun('pln_splu', '55502', 'HVT Jauh Sekali');

        $stats = app(\App\Services\PlnSpluOperatorMatchService::class)->match();

        $this->assertSame(0, $stats['matched']);
        $this->assertSame(0, PlnSpluOperatorMatch::count());
    }
}
