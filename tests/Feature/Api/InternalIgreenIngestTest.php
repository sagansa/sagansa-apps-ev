<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\IgreenPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalIgreenIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-11-28T02:20:42Z', 'jumlah' => 1],
        'points' => [[
            'source' => 'igreen', 'external_id' => '000140479801',
            'nama' => 'iGreen Endpoint Test', 'lat' => -6.2, 'lng' => 106.8,
            'operator' => 'iGreen+', 'status' => 'Dalam Layanan', 'jumlah_poin' => 4,
            'konektor' => [['nama' => 'CCS2', 'daya_kw' => null, 'jumlah' => 4, 'status' => null]],
            'igreen' => [
                'sta_status' => 50,
                'gun' => ['dc_total' => 4, 'dc_free' => 4, 'dc_charging' => 0, 'ac_total' => 0, 'ac_free' => 0, 'ac_charging' => 0],
                'currency' => 'IDR',
                'harga' => [['mulai' => '07:00', 'selesai' => '24:00', 'dc_kwh_idr' => 2467.0, 'dc_servis_idr' => 0.0, 'ac_kwh_idr' => 2467.0, 'ac_servis_idr' => 0.0]],
                'jam_operasional' => '24 jam',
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

        $this->postJson('/api/v1/internal/spklu/igreen-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer ',
        ])->assertStatus(401);

        $this->assertSame(0, IgreenPoint::count());
    }

    public function test_token_salah_ditolak_401(): void
    {
        $this->postJson('/api/v1/internal/spklu/igreen-import', self::SNAPSHOT)
            ->assertStatus(401);

        $this->postJson('/api/v1/internal/spklu/igreen-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer token-salah',
        ])->assertStatus(401);

        $this->assertSame(0, IgreenPoint::count());
    }

    public function test_post_snapshot_valid_200(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/igreen-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 1);
        $response->assertJsonPath('hydrate.created', 1);

        $this->assertSame(1, IgreenPoint::count());
        $this->assertSame(1, ChargingStation::where('source', 'igreen')->count());
    }

    public function test_body_bukan_snapshot_422(): void
    {
        $this->postJson('/api/v1/internal/spklu/igreen-import', ['metadata' => []], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_gate_ditolak_422(): void
    {
        $titik = [];
        foreach (range(1, 10) as $i) {
            $titik[] = [
                'external_id' => sprintf('00014047%03d', $i), 'nama' => "Titik $i",
                'lat' => -6.2 + $i * 0.01, 'lng' => 106.8,
                'operator' => 'iGreen+', 'status' => null, 'jumlah_poin' => 1,
                'konektor' => [['nama' => 'CCS2', 'daya_kw' => null, 'jumlah' => 1, 'status' => null]],
            ];
        }
        app(\App\Services\IgreenSyncService::class)->import(['metadata' => [], 'points' => $titik]);

        $this->postJson('/api/v1/internal/spklu/igreen-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(10, IgreenPoint::count());
    }
}
