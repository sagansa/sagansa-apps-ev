<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\Provider;
use App\Models\ProviderPoint;
use App\Models\VoltronPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Jalur ingest generik provider snapshot (spec 2026-12-04) — HVT pengguna
 * pertama. Pola InternalVoltronIngestTest; perbedaan sadar: external_id
 * string hex (HVT), whitelist source generik di controller, gate ratio
 * dari spklu.provider_gate_ratios.
 */
class InternalProviderSnapshotIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-04T01:00:00Z', 'jumlah' => 1],
        'points' => [[
            'source' => 'hvt',
            'external_id' => '6aa0e27991f76d6be865a57a',
            'nama' => 'SPKLU HVT Uji Endpoint', 'lat' => -6.2, 'lng' => 106.8,
            'operator' => 'GaadinEV (HighVolt Technology)',
            'status' => 'Available', 'jumlah_poin' => 2,
            'konektor' => [['nama' => 'CCS2', 'daya_kw' => 30.0, 'jumlah' => 2, 'status' => 'Available']],
        ]],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        // Paritas production: provider "HVT Charging" sudah ada.
        Provider::query()->create(['name' => 'HVT Charging', 'status' => 1]);
    }

    public function test_ingest_sukses_dengan_token_valid(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/hvt-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 1);
        $response->assertJsonPath('hydrate.created', 1);

        $this->assertSame(1, ProviderPoint::where('source', 'hvt')->count());
        $this->assertSame(1, ChargingStation::where('source', 'hvt')->count());

        // external_id hex tersimpan verbatim (bukan di-cast int).
        $this->assertSame('6aa0e27991f76d6be865a57a',
            ProviderPoint::query()->first()->external_id);
    }

    public function test_token_salah_atau_hilang_401(): void
    {
        $this->postJson('/api/v1/internal/spklu/hvt-import', self::SNAPSHOT)
            ->assertStatus(401);

        $this->postJson('/api/v1/internal/spklu/hvt-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer token-salah',
        ])->assertStatus(401);

        $this->assertSame(0, ProviderPoint::count());
    }

    public function test_token_env_kosong_endpoint_mati(): void
    {
        config(['spklu.ingest_token' => '']);

        $this->postJson('/api/v1/internal/spklu/hvt-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer ',
        ])->assertStatus(401);

        $this->assertSame(0, ProviderPoint::count());
    }

    public function test_source_di_luar_whitelist_422(): void
    {
        $this->postJson('/api/v1/internal/spklu/foobar-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(0, ProviderPoint::count());
    }

    public function test_payload_invalid_422(): void
    {
        $this->postJson('/api/v1/internal/spklu/hvt-import', ['metadata' => []], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_titik_tanpa_external_id_422(): void
    {
        $snapshot = self::SNAPSHOT;
        $snapshot['points'] = [['nama' => 'Tanpa ID', 'lat' => -6.2, 'lng' => 106.8]];

        $this->postJson('/api/v1/internal/spklu/hvt-import', $snapshot, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');
    }

    public function test_sanity_gate_422_dan_data_tidak_berubah(): void
    {
        // Seed baseline 10 titik via import langsung (baseline > 0 → gate aktif).
        $titik = [];
        foreach (range(1, 10) as $i) {
            $titik[] = [
                'external_id' => "bbbb0000000000000000000$i",
                'nama' => "Titik $i", 'lat' => -6.2 + $i * 0.01, 'lng' => 106.8,
                'operator' => 'GaadinEV (HighVolt Technology)', 'status' => 'Available',
                'jumlah_poin' => 1,
                'konektor' => [['nama' => 'CCS2', 'daya_kw' => 30.0, 'jumlah' => 1, 'status' => 'Available']],
            ];
        }
        app(\App\Services\ProviderSnapshotSyncService::class, ['source' => 'hvt'])
            ->import(['metadata' => [], 'points' => $titik]);

        // Body hanya 1 titik < 80% × 10 → gate menolak, DB utuh.
        $this->postJson('/api/v1/internal/spklu/hvt-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(10, ProviderPoint::where('source', 'hvt')->count());
    }

    public function test_diambil_pada_bukan_tanggal_422_bukan_500(): void
    {
        $snapshot = self::SNAPSHOT;
        $snapshot['metadata']['diambil_pada'] = 'bukan-tanggal';

        $this->postJson('/api/v1/internal/spklu/hvt-import', $snapshot, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(0, ProviderPoint::count());
    }

    public function test_reimport_idempoten_updated_bukan_duplikat(): void
    {
        $this->postJson('/api/v1/internal/spklu/hvt-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        $this->postJson('/api/v1/internal/spklu/hvt-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk()
            ->assertJsonPath('import.updated', 1)
            ->assertJsonPath('import.pruned', 0);

        $this->assertSame(1, ProviderPoint::where('source', 'hvt')->count());
    }

    public function test_route_eksplisit_lama_tetap_menang_atas_route_generik(): void
    {
        // Route eksplisit voltron-import terdaftar sebelum {source}-import —
        // snapshot voltron harus terus masuk jalur lama, bukan 422 whitelist.
        $this->postJson('/api/v1/internal/spklu/voltron-import', [
            'metadata' => ['diambil_pada' => '2026-12-04T01:00:00Z'],
            'points' => [[
                'source' => 'voltron', 'external_id' => 500160,
                'nama' => 'Voltron Uji Presedensi Route', 'lat' => -6.2, 'lng' => 106.8,
                'operator' => 'Voltron', 'status' => 'Available', 'jumlah_poin' => 1,
                'konektor' => [['nama' => 'CCS 2', 'daya_kw' => 60.0, 'jumlah' => 1, 'status' => 'Available']],
            ]],
        ], ['Authorization' => 'Bearer rahasia-ingest'])
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        // Jalur lama menulis tabel lama, BUKAN provider_points.
        $this->assertSame(1, VoltronPoint::count());
        $this->assertSame(0, ProviderPoint::count());
    }
}
