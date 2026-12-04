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
 * DayaGreen — konsumen kedua jalur generik provider snapshot (spec
 * 2026-12-04). Beda dengan HVT: operator snapshot "Dayagreen" exact-match
 * provider existing — tanpa alias seed, tanpa auto-create; konektor
 * ber-status OCPI lowercase untuk availability; SOURCES_FETCH += dayagreen.
 */
class DayagreenGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-04T02:00:00Z', 'jumlah' => 2],
        'points' => [
            [
                'source' => 'dayagreen', 'external_id' => '69',
                'nama' => 'Senayan Park', 'lat' => -6.2122975, 'lng' => 106.8053066,
                'alamat' => 'Jl. Gerbang Pemuda No.3', 'kota' => 'Jakarta Pusat',
                'provinsi' => 'DKI Jakarta',
                'operator' => 'Dayagreen', 'status' => null, 'jumlah_poin' => 3,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 50.0, 'jumlah' => 2, 'status' => 'available'],
                    ['nama' => 'Type2', 'daya_kw' => 7.0, 'jumlah' => 1, 'status' => null],
                ],
            ],
            [
                'source' => 'dayagreen', 'external_id' => '80',
                'nama' => 'Hyundai Training Academy', 'lat' => -6.36, 'lng' => 106.89,
                'operator' => 'Dayagreen', 'status' => null, 'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'Type2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => null],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        // Paritas production: provider "Dayagreen" sudah ada (era CSV master).
        Provider::query()->create(['name' => 'Dayagreen', 'status' => 1]);
    }

    public function test_ingest_dayagreen_diterima_jalur_generik(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/dayagreen-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 2);
        $response->assertJsonPath('hydrate.created', 2);

        $this->assertSame(2, ProviderPoint::where('source', 'dayagreen')->count());
        $this->assertSame(2, ChargingStation::where('source', 'dayagreen')->count());
        // external_id string tersimpan verbatim.
        $this->assertSame('69', ProviderPoint::query()->first()->external_id);
    }

    public function test_hydrate_provider_exact_tanpa_auto_create(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'dayagreen'])
            ->sync(self::SNAPSHOT);

        // Exact-match provider existing — TIDAK ada duplikasi auto-create.
        $this->assertSame(1, Provider::query()->where('name', 'Dayagreen')->count());

        $station = ChargingStation::query()->where('source', 'dayagreen')->first();
        $this->assertNotNull($station);
        $this->assertSame('Dayagreen', $station->provider_name);
        $this->assertNotNull($station->provider_id);
        // Availability dari status konektor OCPI lowercase.
        $this->assertSame('available', $station->availability_level);
        $this->assertSame(2, (int) $station->available_count);
        $this->assertSame(0, (int) $station->charging_count);
    }

    public function test_serving_menyertakan_sumber_dayagreen(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'dayagreen'])
            ->sync(self::SNAPSHOT);

        $this->assertContains('dayagreen', CanonicalStationHydrateService::SOURCES_FETCH);

        $sumber = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('dayagreen', $sumber);
    }

    public function test_reimport_idempoten(): void
    {
        $layanan = app(ProviderSnapshotSyncService::class, ['source' => 'dayagreen']);
        $layanan->sync(self::SNAPSHOT);
        $layanan->sync(self::SNAPSHOT);

        $this->assertSame(2, ProviderPoint::where('source', 'dayagreen')->count());
        $this->assertSame(2, ChargingStation::where('source', 'dayagreen')->count());
    }
}
