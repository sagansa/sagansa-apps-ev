<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\Provider;
use App\Models\ProviderPoint;
use App\Services\CanonicalStationHydrateService;
use App\Services\ProviderSnapshotSyncService;
use App\Support\SpkluServing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * STROOM — konsumen kelima jalur generik provider snapshot (pola
 * charge_plus 2026-12-06). Beda dengan ChargePlus: operator snapshot
 * "Stroom" exact-match provider resmi "Stroom" (era CSV master) — seed
 * alias 'stroom' hanya proteksi ejaan masa depan; external_id numerik
 * string dari fetcher; SOURCES_FETCH += stroom. Gate/auth/whitelist
 * source-agnostic sudah di-cover InternalProviderSnapshotIngestTest.
 */
class StroomGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-06T01:00:00Z', 'jumlah' => 2],
        'points' => [
            [
                'source' => 'stroom', 'external_id' => '98',
                'nama' => 'PPI Essence Darmawangsa', 'lat' => -6.257397538, 'lng' => 106.804891895,
                'alamat' => 'Jl. Darmawangsa-X No.86', 'kota' => 'Jakarta',
                'provinsi' => 'Special Capital Region of Jakarta',
                'operator' => 'Stroom', 'status' => 'Dalam Layanan', 'jumlah_poin' => 7,
                'konektor' => [
                    ['nama' => 'Energy AC22kW', 'daya_kw' => 22.0, 'jumlah' => 3, 'status' => 'available'],
                    ['nama' => 'Energy DC40kW', 'daya_kw' => 40.0, 'jumlah' => 2, 'status' => 'available'],
                ],
            ],
            [
                'source' => 'stroom', 'external_id' => '97',
                'nama' => 'Stroom Hub Kuningan', 'lat' => -6.23, 'lng' => 106.83,
                'operator' => 'Stroom', 'status' => null, 'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'Energy DC60kW', 'daya_kw' => 60.0, 'jumlah' => 1, 'status' => 'charging'],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        // Paritas production: provider "Stroom" sudah ada (era CSV master).
        Provider::query()->create(['name' => 'Stroom', 'status' => 1]);
    }

    public function test_ingest_stroom_diterima_jalur_generik(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/stroom-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 2);
        $response->assertJsonPath('hydrate.created', 2);

        $this->assertSame(2, ProviderPoint::where('source', 'stroom')->count());
        $this->assertSame(2, ChargingStation::where('source', 'stroom')->count());
        // external_id numerik string tersimpan verbatim.
        $this->assertSame('98', ProviderPoint::query()->orderBy('id')->first()->external_id);
    }

    public function test_hydrate_provider_resmi_exact_match_tanpa_auto_create(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'stroom'])
            ->sync(self::SNAPSHOT);

        // Operator snapshot "Stroom" exact-match nama resmi — provider
        // existing terpakai, auto-create TIDAK terpicu, tidak ada duplikat.
        $this->assertSame(1, Provider::query()->where('name', 'Stroom')->count());

        $station = ChargingStation::query()
            ->where('source', 'stroom')
            ->where('source_station_id', '98')
            ->first();
        $this->assertNotNull($station);
        $this->assertSame('Stroom', $station->provider_name);
        $this->assertSame('Stroom', $station->nama_badan_usaha);
        $this->assertNotNull($station->provider_id);
        // 5 konektor available (3 AC + 2 DC) → level 'available' (avail > 0).
        $this->assertSame('available', $station->availability_level);
        $this->assertSame(5, (int) $station->available_count);
        $this->assertSame(0, (int) $station->finishing_count);
    }

    public function test_serving_menyertakan_sumber_stroom(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'stroom'])
            ->sync(self::SNAPSHOT);

        $this->assertContains('stroom', CanonicalStationHydrateService::SOURCES_FETCH);

        $sumber = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('stroom', $sumber);
    }

    public function test_reimport_idempoten(): void
    {
        $layanan = app(ProviderSnapshotSyncService::class, ['source' => 'stroom']);
        $layanan->sync(self::SNAPSHOT);
        $layanan->sync(self::SNAPSHOT);

        $this->assertSame(2, ProviderPoint::where('source', 'stroom')->count());
        $this->assertSame(2, ChargingStation::where('source', 'stroom')->count());
    }
}
