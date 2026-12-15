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
 * Starvo — konsumen keenam jalur generik provider snapshot (standar HVT
 * 2026-12-14, pola stroom). Beda dengan Stroom: status konektor API
 * berkapitalisasi judul ("Available"/"In use") — availabilityCounts
 * me-lowercase sehingga "Available" terhitung; "In use" tidak (paritas
 * HVT). external_id numerik string dari jalur API (jalur UI-scrape lama
 * memakai slug "ui-…"). Provider "Starvo" sudah ada (era CSV master) —
 * seed exact-match agar auto-create tidak terpicu.
 */
class StarvoGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-14T01:00:00Z', 'jumlah' => 2],
        'points' => [
            [
                'source' => 'starvo', 'external_id' => '12',
                'nama' => 'Starvo Hub Kuningan', 'lat' => -6.23, 'lng' => 106.83,
                'alamat' => 'Jl. Kuningan', 'kota' => 'Jakarta', 'provinsi' => null,
                'operator' => 'Starvo', 'status' => 'Buka', 'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 50.0, 'jumlah' => 1, 'status' => 'Available'],
                ],
            ],
            [
                'source' => 'starvo', 'external_id' => '13',
                'nama' => 'Starvo Ciputra Grogol', 'lat' => -6.168265, 'lng' => 106.786550,
                'alamat' => 'Jl. Letjen S. Parman', 'kota' => null, 'provinsi' => null,
                'operator' => 'Starvo', 'status' => 'Buka', 'jumlah_poin' => 2,
                'konektor' => [
                    ['nama' => 'AC', 'daya_kw' => 22.0, 'jumlah' => 2, 'status' => 'In use'],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        // Paritas production: provider "Starvo" sudah ada (era CSV master).
        Provider::query()->create(['name' => 'Starvo', 'status' => 1]);
    }

    public function test_ingest_starvo_diterima_jalur_generik(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/starvo-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 2);
        $response->assertJsonPath('hydrate.created', 2);

        $this->assertSame(2, ProviderPoint::where('source', 'starvo')->count());
        $this->assertSame(2, ChargingStation::where('source', 'starvo')->count());
        $this->assertSame('12', ProviderPoint::query()->orderBy('id')->first()->external_id);
    }

    public function test_hydrate_provider_resmi_exact_match_tanpa_auto_create(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'starvo'])
            ->sync(self::SNAPSHOT);

        // Operator snapshot "Starvo" exact-match nama resmi — provider
        // existing terpakai, auto-create TIDAK terpicu, tidak ada duplikat.
        $this->assertSame(1, Provider::query()->where('name', 'Starvo')->count());

        $station = ChargingStation::query()
            ->where('source', 'starvo')
            ->where('source_station_id', '12')
            ->first();
        $this->assertNotNull($station);
        $this->assertSame('Starvo', $station->provider_name);
        $this->assertSame('Starvo', $station->nama_badan_usaha);
        $this->assertNotNull($station->provider_id);
        // Konektor "Available" di-lowercase dan terhitung; "In use" tidak
        // (paritas HVT) — 1 dari 2 stasiun punya slot bebas.
        $this->assertSame('available', $station->availability_level);
        $this->assertSame(1, (int) $station->available_count);
    }

    public function test_serving_menyertakan_sumber_starvo(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'starvo'])
            ->sync(self::SNAPSHOT);

        $this->assertContains('starvo', CanonicalStationHydrateService::SOURCES_FETCH);

        $sumber = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('starvo', $sumber);
    }

    public function test_reimport_idempoten(): void
    {
        $layanan = app(ProviderSnapshotSyncService::class, ['source' => 'starvo']);
        $layanan->sync(self::SNAPSHOT);
        $layanan->sync(self::SNAPSHOT);

        $this->assertSame(2, ProviderPoint::where('source', 'starvo')->count());
        $this->assertSame(2, ChargingStation::where('source', 'starvo')->count());
    }
}
