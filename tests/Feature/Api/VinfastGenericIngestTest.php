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
 * VinFast — konsumen keenam jalur generik provider snapshot (pola stroom
 * 2026-12-06). Operator titik = brand asli (PLN existing, EVCuzz auto-create);
 * external_id = id HERE (string base64-ish). Gate/auth/whitelist
 * source-agnostic sudah di-cover InternalProviderSnapshotIngestTest.
 */
class VinfastGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-10T01:00:00Z', 'jumlah' => 2,
                       'negara' => 'IDN', 'jumlah_sebelum_dedup' => 2,
                       'jumlah_dibuang_dedup' => 0, 'dedup_radius_m' => 120],
        'points' => [
            [
                'source' => 'vinfast', 'external_id' => 'ZGY6dmluZmFzdC0x',
                'nama' => 'SPKLU VinFast Sudirman', 'lat' => -6.2088, 'lng' => 106.8216,
                'alamat' => 'Jl. Jend. Sudirman', 'kota' => 'Jakarta Pusat',
                'provinsi' => 'DKI Jakarta', 'operator' => 'PLN', 'status' => 'Tersedia',
                'jumlah_poin' => 2,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 50.0, 'jumlah' => 2, 'status' => 'Available'],
                ],
            ],
            [
                'source' => 'vinfast', 'external_id' => 'ZGY6dmluZmFzdC0y',
                'nama' => 'EVCuzz Hub Kemang', 'lat' => -6.2606, 'lng' => 106.8130,
                'alamat' => 'Jl. Kemang Raya', 'kota' => 'Jakarta Selatan',
                'provinsi' => 'DKI Jakarta', 'operator' => 'EVCuzz', 'status' => 'Tersedia',
                'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'Type 2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'Available'],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        // Paritas production: provider "PLN" sudah ada (era CSV master).
        Provider::query()->create(['name' => 'PLN', 'status' => 1]);
    }

    public function test_ingest_vinfast_diterima_jalur_generik(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/vinfast-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 2);
        $response->assertJsonPath('hydrate.created', 2);

        $this->assertSame(2, ProviderPoint::where('source', 'vinfast')->count());
        $this->assertSame(2, ChargingStation::where('source', 'vinfast')->count());
        $this->assertSame('ZGY6dmluZmFzdC0x',
            ProviderPoint::query()->orderBy('id')->first()->external_id);
    }

    public function test_hydrate_operator_brand_exact_match_dan_auto_create_brand_baru(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'vinfast'])
            ->sync(self::SNAPSHOT);

        // PLN existing dipakai ulang — tidak dibuat duplikat.
        $this->assertSame(1, Provider::query()->where('name', 'PLN')->count());
        // Brand baru (EVCuzz) auto-create satu provider.
        $this->assertSame(1, Provider::query()->where('name', 'EVCuzz')->count());

        $station = ChargingStation::query()
            ->where('source', 'vinfast')
            ->where('source_station_id', 'ZGY6dmluZmFzdC0x')
            ->first();
        $this->assertNotNull($station);
        $this->assertSame('PLN', $station->provider_name);
        $this->assertNotNull($station->provider_id);
        $this->assertSame('available', $station->availability_level);
        $this->assertSame(2, (int) $station->available_count);
    }

    public function test_serving_menyertakan_sumber_vinfast(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'vinfast'])
            ->sync(self::SNAPSHOT);

        $this->assertContains('vinfast', CanonicalStationHydrateService::SOURCES_FETCH);

        $sumber = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('vinfast', $sumber);
    }

    public function test_reimport_idempoten(): void
    {
        $layanan = app(ProviderSnapshotSyncService::class, ['source' => 'vinfast']);
        $layanan->sync(self::SNAPSHOT);
        $layanan->sync(self::SNAPSHOT);

        $this->assertSame(2, ProviderPoint::where('source', 'vinfast')->count());
        $this->assertSame(2, ChargingStation::where('source', 'vinfast')->count());
    }
}
