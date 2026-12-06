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
 * ChargePlus — konsumen ketiga jalur generik provider snapshot (pola
 * dayagreen 2026-12-04). Beda dengan Dayagreen: operator snapshot
 * "ChargePlus" TIDAK exact-match provider resmi "Charge+" — pemetaan
 * lewat seed alias (pola HVT), tanpa auto-create; external_id ber-prefix
 * "charge-plus-" dari fetcher; SOURCES_FETCH += charge_plus.
 */
class ChargePlusGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-06T01:00:00Z', 'jumlah' => 2],
        'points' => [
            [
                'source' => 'charge_plus', 'external_id' => 'charge-plus-42',
                'nama' => 'ChargePlus Hub Sudirman', 'lat' => -6.2900404, 'lng' => 106.7811424,
                'alamat' => 'Jl. Jend. Sudirman, Jakarta', 'kota' => 'Jakarta Selatan',
                'provinsi' => 'DKI Jakarta',
                'operator' => 'ChargePlus', 'status' => null, 'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 50.0, 'jumlah' => 1, 'status' => 'Available'],
                ],
            ],
            [
                'source' => 'charge_plus', 'external_id' => 'charge-plus-43',
                'nama' => 'ChargePlus Hub Kemang', 'lat' => -6.26, 'lng' => 106.82,
                'operator' => 'ChargePlus', 'status' => null, 'jumlah_poin' => 2,
                'konektor' => [
                    ['nama' => 'Type2', 'daya_kw' => 22.0, 'jumlah' => 2, 'status' => null],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        // Paritas production: provider "Charge+" sudah ada (era CSV master).
        Provider::query()->create(['name' => 'Charge+', 'status' => 1]);
    }

    public function test_ingest_charge_plus_diterima_jalur_generik(): void
    {
        // URL source = id registry verbatim (underscore) — constraint route
        // generik sengaja tanpa '-' agar route eksplisit lama tetap menang.
        $response = $this->postJson('/api/v1/internal/spklu/charge_plus-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 2);
        $response->assertJsonPath('hydrate.created', 2);

        $this->assertSame(2, ProviderPoint::where('source', 'charge_plus')->count());
        $this->assertSame(2, ChargingStation::where('source', 'charge_plus')->count());
        // external_id ber-prefix tersimpan verbatim.
        $this->assertSame('charge-plus-42', ProviderPoint::query()->orderBy('id')->first()->external_id);
    }

    public function test_hydrate_provider_resmi_dari_alias_tanpa_auto_create(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'charge_plus'])
            ->sync(self::SNAPSHOT);

        // Alias memetakan operator snapshot "ChargePlus" → "Charge+";
        // provider existing terpakai, auto-create TIDAK terpicu.
        $this->assertSame(1, Provider::query()->where('name', 'Charge+')->count());
        $this->assertSame(0, Provider::query()->where('name', 'ChargePlus')->count());

        $station = ChargingStation::query()->where('source', 'charge_plus')->first();
        $this->assertNotNull($station);
        $this->assertSame('Charge+', $station->provider_name);
        $this->assertSame('Charge+', $station->nama_badan_usaha);
        $this->assertNotNull($station->provider_id);
        $this->assertSame('available', $station->availability_level);
        $this->assertSame(1, (int) $station->available_count);
    }

    public function test_serving_menyertakan_sumber_charge_plus(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'charge_plus'])
            ->sync(self::SNAPSHOT);

        $this->assertContains('charge_plus', CanonicalStationHydrateService::SOURCES_FETCH);

        $sumber = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('charge_plus', $sumber);
    }

    public function test_reimport_idempoten(): void
    {
        $layanan = app(ProviderSnapshotSyncService::class, ['source' => 'charge_plus']);
        $layanan->sync(self::SNAPSHOT);
        $layanan->sync(self::SNAPSHOT);

        $this->assertSame(2, ProviderPoint::where('source', 'charge_plus')->count());
        $this->assertSame(2, ChargingStation::where('source', 'charge_plus')->count());
    }
}
