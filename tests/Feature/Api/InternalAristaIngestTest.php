<?php

namespace Tests\Feature\Api;

use App\Models\AristaPoint;
use App\Models\ChargingStation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalAristaIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-03T08:58:51Z', 'jumlah' => 1],
        'points' => [[
            'source' => 'arista', 'external_id' => '78',
            'nama' => 'Arista Endpoint Test', 'lat' => -6.2, 'lng' => 106.8,
            'operator' => 'Arista Power', 'status' => null, 'jumlah_poin' => 2,
            'konektor' => [['nama' => 'TYPE2', 'daya_kw' => 7.0, 'jumlah' => 2, 'status' => 'available']],
            'arista' => [
                'station_type' => 'Dealership',
                'phone' => null,
                'gun' => ['dc_total' => 0, 'dc_free' => 0, 'dc_charging' => 0, 'ac_total' => 2, 'ac_free' => 2, 'ac_charging' => 0],
                'harga' => ['per_kwh' => 2467.0, 'ppn' => 11.0, 'pbjttl' => -0.6, 'service_fee' => 0.0],
                'chargepoints' => [
                    ['id' => 124, 'name' => 'Outdoor Area 1', 'status' => 'Available',
                     'connectors' => [['id' => 1, 'type' => 'TYPE2', 'current' => 'AC', 'status' => 'Available', 'price_per_kwh' => 2467.0]]],
                ],
            ],
        ]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
    }

    public function test_token_kosong_ditolak_401(): void
    {
        config(['spklu.ingest_token' => '']);

        $this->postJson('/api/v1/internal/spklu/arista-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer ',
        ])->assertStatus(401);

        $this->assertSame(0, AristaPoint::count());
    }

    public function test_token_salah_ditolak_401(): void
    {
        $this->postJson('/api/v1/internal/spklu/arista-import', self::SNAPSHOT)
            ->assertStatus(401);

        $this->postJson('/api/v1/internal/spklu/arista-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer token-salah',
        ])->assertStatus(401);

        $this->assertSame(0, AristaPoint::count());
    }

    public function test_post_snapshot_valid_200(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/arista-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 1);
        $response->assertJsonPath('hydrate.created', 1);

        $this->assertSame(1, AristaPoint::count());
        $this->assertSame(1, ChargingStation::where('source', 'arista')->count());
    }

    public function test_body_bukan_snapshot_422(): void
    {
        $this->postJson('/api/v1/internal/spklu/arista-import', ['metadata' => []], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_gate_ditolak_422(): void
    {
        $titik = [];
        foreach (range(1, 10) as $i) {
            $titik[] = [
                'external_id' => sprintf('%03d', $i), 'nama' => "Titik $i",
                'lat' => -6.2 + $i * 0.01, 'lng' => 106.8,
                'operator' => 'Arista Power', 'status' => null, 'jumlah_poin' => 1,
                'konektor' => [['nama' => 'CCS2', 'daya_kw' => 120.0, 'jumlah' => 1, 'status' => null]],
            ];
        }
        app(\App\Services\AristaSyncService::class)->import(['metadata' => [], 'points' => $titik]);

        $this->postJson('/api/v1/internal/spklu/arista-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(10, AristaPoint::count());
    }
}
