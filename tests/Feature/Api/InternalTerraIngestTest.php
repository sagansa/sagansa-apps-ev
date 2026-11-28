<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\TerraChargePoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalTerraIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-11-28T23:30:00Z', 'jumlah' => 1],
        'points' => [[
            'source' => 'terra_charge', 'external_id' => 'terra-charge-999',
            'nama' => 'Terra Endpoint Test', 'lat' => -6.2, 'lng' => 106.8,
            'operator' => 'Terra Charge', 'status' => null, 'jumlah_poin' => 1,
            'konektor' => [['nama' => 'TYPE2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'Available']],
            'terra_charge' => [
                'chargers' => [], 'harga' => [],
                'harga_stasiun' => ['price_per_unit_ac' => 2475.0, 'currency' => 'Rp'],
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

        $this->postJson('/api/v1/internal/spklu/terra-charge-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer ',
        ])->assertStatus(401);

        $this->assertSame(0, TerraChargePoint::count());
    }

    public function test_token_salah_ditolak_401(): void
    {
        $this->postJson('/api/v1/internal/spklu/terra-charge-import', self::SNAPSHOT)
            ->assertStatus(401);

        $this->postJson('/api/v1/internal/spklu/terra-charge-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer token-salah',
        ])->assertStatus(401);

        $this->assertSame(0, TerraChargePoint::count());
    }

    public function test_post_snapshot_valid_200(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/terra-charge-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 1);
        $response->assertJsonPath('hydrate.created', 1);

        $this->assertSame(1, TerraChargePoint::count());
        $this->assertSame(1, ChargingStation::where('source', 'terra_charge')->count());
    }

    public function test_body_bukan_snapshot_422(): void
    {
        $this->postJson('/api/v1/internal/spklu/terra-charge-import', ['metadata' => []], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_gate_ditolak_422(): void
    {
        $titik = [];
        foreach (range(1, 10) as $i) {
            $titik[] = [
                'external_id' => "terra-charge-$i", 'nama' => "Titik $i",
                'lat' => -6.2 + $i * 0.01, 'lng' => 106.8,
                'operator' => 'Terra Charge', 'status' => null, 'jumlah_poin' => 1,
                'konektor' => [['nama' => 'TYPE2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'Available']],
            ];
        }
        app(\App\Services\TerraChargeSyncService::class)->import(['metadata' => [], 'points' => $titik]);

        $this->postJson('/api/v1/internal/spklu/terra-charge-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(10, TerraChargePoint::count());
    }
}
