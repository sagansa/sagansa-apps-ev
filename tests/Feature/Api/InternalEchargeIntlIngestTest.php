<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\EchargeIntlPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalEchargeIntlIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-11-28T02:20:44Z', 'jumlah' => 1],
        'points' => [[
            'source' => 'echarge_intl', 'external_id' => '27999',
            'nama' => 'E-Charge Endpoint Test', 'lat' => -6.2, 'lng' => 106.8,
            'operator' => 'E-Charge International', 'status' => null, 'jumlah_poin' => 2,
            'konektor' => [['nama' => 'CCS2', 'daya_kw' => null, 'jumlah' => 1, 'status' => null]],
            'echarge' => ['elect_fee_idr' => 1444.0, 'service_fee_idr' => 756.0],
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

        $this->postJson('/api/v1/internal/spklu/echarge-intl-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer ',
        ])->assertStatus(401);

        $this->assertSame(0, EchargeIntlPoint::count());
    }

    public function test_token_salah_ditolak_401(): void
    {
        $this->postJson('/api/v1/internal/spklu/echarge-intl-import', self::SNAPSHOT)
            ->assertStatus(401);

        $this->postJson('/api/v1/internal/spklu/echarge-intl-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer token-salah',
        ])->assertStatus(401);

        $this->assertSame(0, EchargeIntlPoint::count());
    }

    public function test_post_snapshot_valid_200(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/echarge-intl-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 1);
        $response->assertJsonPath('hydrate.created', 1);

        $this->assertSame(1, EchargeIntlPoint::count());
        $this->assertSame(1, ChargingStation::where('source', 'echarge_intl')->count());
    }

    public function test_body_bukan_snapshot_422(): void
    {
        $this->postJson('/api/v1/internal/spklu/echarge-intl-import', ['metadata' => []], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_gate_ditolak_422(): void
    {
        $titik = [];
        foreach (range(1, 10) as $i) {
            $titik[] = [
                'external_id' => "echarge-$i", 'nama' => "Titik $i",
                'lat' => -6.2 + $i * 0.01, 'lng' => 106.8,
                'operator' => 'E-Charge International', 'status' => null, 'jumlah_poin' => 1,
                'konektor' => [['nama' => 'GBT', 'daya_kw' => null, 'jumlah' => 1, 'status' => null]],
            ];
        }
        app(\App\Services\EchargeIntlSyncService::class)->import(['metadata' => [], 'points' => $titik]);

        $this->postJson('/api/v1/internal/spklu/echarge-intl-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(10, EchargeIntlPoint::count());
    }
}
