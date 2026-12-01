<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\PlnSpluMasterMatch;
use App\Models\PlnSpluOperatorMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Task E (Revisi 2): endpoint pemicu internal match-master & match-operator —
 * Mission Control bisa menjalankan ulang kedua match TANPA SSH. Auth =
 * bearer SPKLU_INGEST_TOKEN (pola InternalSpkluCurationController). Seed
 * mengikuti tests/Feature/Services/PlnSpluMasterMatchTest & PlnSpluOperatorMatchTest.
 */
class InternalPlnSpluMatchEndpointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
    }

    private function master(string $sid, string $nama, float $lat = -6.2): ChargingStation
    {
        return ChargingStation::create([
            'source' => 'pln', 'source_station_id' => $sid, 'nama_lokasi' => $nama,
            'latitude' => $lat, 'longitude' => 106.8, 'country_code' => 'ID',
            'kategori_tol' => 'TOL', 'kategori_lokasi' => 'Rest Area',
            'provinsi' => 'Jawa Barat', 'kabupaten_kota' => 'Kab. Bogor',
        ]);
    }

    private function fetch(string $sid, string $nama, float $lat = -6.2): ChargingStation
    {
        return ChargingStation::create([
            'source' => 'voltron', 'source_station_id' => $sid, 'nama_lokasi' => $nama,
            'latitude' => $lat, 'longitude' => 106.8, 'country_code' => 'ID',
            'nama_badan_usaha' => 'HVT', 'provider_name' => 'HVT',
        ]);
    }

    private function splu(string $sid, string $nama, float $lat = -6.2): ChargingStation
    {
        return ChargingStation::create([
            'source' => 'pln_splu', 'source_station_id' => $sid, 'nama_lokasi' => $nama,
            'latitude' => $lat, 'longitude' => 106.8, 'country_code' => 'ID',
        ]);
    }

    public function test_match_master_token_valid_200_dan_stats(): void
    {
        $m = $this->master('M1', 'SPKLU Sukaraja Permai');
        $this->splu('70001', 'SPKLU Sukaraja Permai 2', -6.2001); // ~11 m

        $res = $this->postJson('/api/v1/internal/spklu/match-master', [], [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $res->assertOk()->assertJsonPath('status', 'ok');
        $this->assertGreaterThanOrEqual(1, $res->json('match_master.matched'));

        $row = PlnSpluMasterMatch::where('pln_splu_external_id', '70001')->first();
        $this->assertNotNull($row);
        $this->assertSame($m->id, $row->master_station_id);
    }

    public function test_match_operator_token_valid_200(): void
    {
        $fetch = $this->fetch('v1', 'HVT Sudirman Plaza');
        $this->splu('55501', 'HVT Sudirman Plaza 2', -6.2001); // ~11 m

        $res = $this->postJson('/api/v1/internal/spklu/match-operator', [], [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $res->assertOk()->assertJsonPath('status', 'ok');
        $this->assertGreaterThanOrEqual(1, $res->json('match_operator.matched'));

        $this->assertTrue(
            PlnSpluOperatorMatch::where('pln_splu_external_id', '55501')
                ->where('charging_station_id', $fetch->id)
                ->exists()
        );
    }

    public function test_match_master_param_di_luar_jangkauan_422(): void
    {
        // radius_m = 0 → semua jarak > 0 keluar; sim_pct = 101 → tak
        // terpenuhi. Garbage input tak boleh diam-diam jadi 0 (radius 0 /
        // sim 0 = match literal semua) — wajib 422.
        $this->postJson('/api/v1/internal/spklu/match-master', ['radius_m' => 0], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)->assertJsonValidationErrors('radius_m');

        $this->postJson('/api/v1/internal/spklu/match-master', ['sim_pct' => 101], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)->assertJsonValidationErrors('sim_pct');
    }

    public function test_match_endpoints_token_wajib_401(): void
    {
        // Tanpa token.
        $this->postJson('/api/v1/internal/spklu/match-master')->assertStatus(401);
        $this->postJson('/api/v1/internal/spklu/match-operator')->assertStatus(401);

        // Token salah.
        $this->postJson('/api/v1/internal/spklu/match-master', [], [
            'Authorization' => 'Bearer token-salah',
        ])->assertStatus(401);
        $this->postJson('/api/v1/internal/spklu/match-operator', [], [
            'Authorization' => 'Bearer token-salah',
        ])->assertStatus(401);
    }
}
