<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\Provider;
use App\Models\ProviderPoint;
use App\Support\SpkluServing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ParkingPlusGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-16T13:28:27Z', 'jumlah' => 2],
        'points' => [
            [
                'source' => 'parking_plus',
                'external_id' => '01a19bd0-918e-7a22-8761-331abddcea6e',
                'nama' => 'Antasari 120kW EV',
                'alamat' => 'Jl. Puri Sakti I No.22',
                'kota' => 'Kota Administrasi Jakarta Selatan',
                'provinsi' => 'DKI Jakarta',
                'lat' => -6.2726207,
                'lng' => 106.8089847,
                'operator' => 'Parking+',
                'status' => null,
                'jumlah_poin' => 14,
                'konektor' => [
                    ['nama' => 'Socket F', 'daya_kw' => 1.1, 'jumlah' => 9, 'status' => null],
                    ['nama' => 'Socket G', 'daya_kw' => 1.1, 'jumlah' => 1, 'status' => null],
                    ['nama' => 'CCS2', 'daya_kw' => 120.0, 'jumlah' => 4, 'status' => null],
                ],
                'parking_plus' => [
                    'location_name' => 'Antasari 120kW EV',
                    'chargepoints' => [
                        [
                            'id' => '01a1a4cb-40ec-7d61-9348-b70a8698d1a9',
                            'nama' => 'Antasari R2 AC',
                            'connectors' => [
                                ['id' => 'gun-ac-1', 'nomor' => 1, 'nama' => 'Socket 1', 'status' => 'Available'],
                            ],
                        ],
                        [
                            'id' => '01a19bdc-9c77-758a-94cb-77fd64de7b8a',
                            'nama' => 'Antasari DC 2',
                            'connectors' => [
                                ['id' => 'gun-dc-1', 'nomor' => 1, 'nama' => 'CCS2 1', 'status' => 'Available'],
                                ['id' => 'gun-dc-2', 'nomor' => 2, 'nama' => 'CCS2 2', 'status' => 'Available'],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'source' => 'parking_plus',
                'external_id' => '01a19b95-8c9b-7e0c-bac7-a60c594d0747',
                'nama' => 'Rajawali Place Office',
                'lat' => -6.206419,
                'lng' => 106.828349,
                'operator' => 'Parking+',
                'jumlah_poin' => 2,
                'konektor' => [
                    ['nama' => 'Type2', 'daya_kw' => 11.0, 'jumlah' => 1, 'status' => null],
                    ['nama' => 'CCS2', 'daya_kw' => 80.0, 'jumlah' => 1, 'status' => null],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        Provider::query()->create(['name' => 'Parking+', 'status' => 1]);
    }

    public function test_ingest_parking_plus_menerima_snapshot_per_lokasi_dan_multi_gun(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/parking_plus-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('import.imported', 2)
            ->assertJsonPath('hydrate.created', 2);

        $this->assertSame(2, ProviderPoint::where('source', 'parking_plus')->count());
        $this->assertSame(2, ChargingStation::where('source', 'parking_plus')->count());
        $this->assertSame(3, ChargingStation::query()
            ->where('source', 'parking_plus')
            ->where('source_station_id', '01a19bd0-918e-7a22-8761-331abddcea6e')
            ->firstOrFail()->chargers()->count());

        $point = ProviderPoint::query()
            ->where('source', 'parking_plus')
            ->where('external_id', '01a19bd0-918e-7a22-8761-331abddcea6e')
            ->firstOrFail();
        $this->assertSame(14, $point->jumlah_poin);
        $this->assertCount(2, $point->raw_payload['parking_plus']['chargepoints']);
        $this->assertCount(2, $point->raw_payload['parking_plus']['chargepoints'][1]['connectors']);
    }

    public function test_serving_menyertakan_lokasi_parking_plus(): void
    {
        app(\App\Services\ProviderSnapshotSyncService::class, ['source' => 'parking_plus'])
            ->sync(self::SNAPSHOT);

        $this->assertContains('parking_plus', \App\Services\CanonicalStationHydrateService::SOURCES_FETCH);
        $sources = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('parking_plus', $sources);
    }

    public function test_reimport_snapshot_idempoten(): void
    {
        $service = app(\App\Services\ProviderSnapshotSyncService::class, ['source' => 'parking_plus']);
        $service->sync(self::SNAPSHOT);
        $service->sync(self::SNAPSHOT);

        $this->assertSame(2, ProviderPoint::where('source', 'parking_plus')->count());
        $this->assertSame(2, ChargingStation::where('source', 'parking_plus')->count());
    }
}
