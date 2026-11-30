<?php

namespace Tests\Feature\Api;

use App\Models\BuzzIdPoint;
use App\Models\ChargingStation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalBuzzIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-11-30T01:00:00Z', 'jumlah' => 1],
        'points' => [[
            'source' => 'buzz', 'external_id' => 7,
            'nama' => 'Sampoerna Strategic Square', 'lat' => -6.2, 'lng' => 106.8,
            'operator' => 'Buzz ID', 'status' => null, 'jumlah_poin' => 2,
            'konektor' => [['nama' => 'DC', 'daya_kw' => 20.0, 'jumlah' => 2, 'status' => null]],
            'buzz' => ['evses' => [['id' => '51', 'status' => 'available']]],
        ]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
    }

    public function test_ingest_sukses_dengan_token_valid(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/buzz-id-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 1);
        $response->assertJsonPath('hydrate.created', 1);

        $this->assertSame(1, BuzzIdPoint::count());
        $this->assertSame(1, ChargingStation::where('source', 'buzz_id')->count());
    }

    public function test_token_salah_atau_hilang_401(): void
    {
        $this->postJson('/api/v1/internal/spklu/buzz-id-import', self::SNAPSHOT)
            ->assertStatus(401);

        $this->postJson('/api/v1/internal/spklu/buzz-id-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer token-salah',
        ])->assertStatus(401);

        $this->assertSame(0, BuzzIdPoint::count());
    }

    public function test_token_env_kosong_endpoint_mati(): void
    {
        config(['spklu.ingest_token' => '']);

        $this->postJson('/api/v1/internal/spklu/buzz-id-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer ',
        ])->assertStatus(401);

        $this->assertSame(0, BuzzIdPoint::count());
    }

    public function test_payload_invalid_422(): void
    {
        $this->postJson('/api/v1/internal/spklu/buzz-id-import', ['metadata' => []], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_sanity_gate_422_dan_data_tidak_berubah(): void
    {
        $titik = [];
        foreach (range(1, 10) as $i) {
            $titik[] = [
                'external_id' => $i, 'nama' => "Titik $i", 'lat' => -6.2 + $i * 0.01, 'lng' => 106.8,
                'operator' => 'Buzz ID', 'status' => null, 'jumlah_poin' => 1,
                'konektor' => [['nama' => 'DC', 'daya_kw' => 20.0, 'jumlah' => 1, 'status' => null]],
            ];
        }
        app(\App\Services\BuzzIdSyncService::class)->import(['metadata' => [], 'points' => $titik]);

        $this->postJson('/api/v1/internal/spklu/buzz-id-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(10, BuzzIdPoint::count());
    }

    public function test_diambil_pada_bukan_tanggal_422_bukan_500(): void
    {
        $snapshot = self::SNAPSHOT;
        $snapshot['metadata']['diambil_pada'] = 'bukan-tanggal';

        $this->postJson('/api/v1/internal/spklu/buzz-id-import', $snapshot, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(0, BuzzIdPoint::count());
    }
}
