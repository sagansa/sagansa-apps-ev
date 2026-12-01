<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\PlnSpluPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalPlnSpluIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-01T01:00:00Z', 'jumlah' => 1],
        'points' => [[
            'source' => 'pln_splu', 'external_id' => '10561',
            'nama' => '(STARVO) Graha Indramas KS. Tubun', 'lat' => -6.199776, 'lng' => 106.80007,
            'alamat' => 'Graha Indramas, Palmerah, Jakarta Barat',
            'operator' => 'Starvo', 'status' => 'Sedang Digunakan', 'jumlah_poin' => 1,
            'konektor' => [['nama' => 'AC TYPE 2', 'daya_kw' => null, 'jumlah' => 1, 'status' => 'charging']],
        ]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
    }

    public function test_import_sukses_masuk_staging_pending_dan_canonical(): void
    {
        $this->postJson('/api/v1/internal/spklu/pln-splu-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('import.imported', 1);

        $this->assertSame(1, PlnSpluPoint::count());
        $this->assertSame('pending', PlnSpluPoint::first()->status_persetujuan);

        // REVISI per-provider (2026-12-01): hydration mengabaikan status —
        // semua titik valid masuk canonical; yang memutus serving adalah
        // gate provider (operator 'Starvo' belum di-approve → tidak tersaji).
        $this->assertSame(1, ChargingStation::where('source', 'pln_splu')->count());
        $this->assertSame(0, \App\Support\SpkluServing::baseQuery()
            ->where('source', 'pln_splu')->count());
    }

    public function test_token_salah_401(): void
    {
        $this->postJson('/api/v1/internal/spklu/pln-splu-import', self::SNAPSHOT)
            ->assertStatus(401);
        $this->assertSame(0, PlnSpluPoint::count());
    }

    public function test_payload_invalid_422(): void
    {
        $this->postJson('/api/v1/internal/spklu/pln-splu-import', ['metadata' => []], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)->assertJsonPath('status', 'error');
    }
}
