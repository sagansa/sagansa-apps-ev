<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\Provider;
use App\Models\ProviderPoint;
use App\Support\SpkluServing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CazgoGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-20T00:42:44Z', 'jumlah' => 3],
        'points' => [
            [
                'source' => 'cazgo',
                'external_id' => '9f1440b7-981f-4a52-b95d-42e7f94d8ecb',
                'nama' => 'Tamansari Hive Apt.',
                'alamat' => 'Jl. DI. Panjaitan Kav. 3-4, Cipinang Cempedak, Jatinegara, Jakarta Timur, 13340',
                'kota' => 'Jakarta Timur',
                'provinsi' => null,
                'kode_pos' => '13340',
                'lat' => -6.2450101,
                'lng' => 106.8752551,
                'operator' => 'Cazgo',
                'status' => 'Dalam Layanan',
                'jumlah_poin' => 2,
                'konektor' => [
                    [
                        'nama' => 'AC Type 2',
                        'daya_kw' => 7.0,
                        'jumlah' => 1,
                        'status' => 'available',
                        'tarif' => ['harga_per_kwh' => 2475.0, 'biaya_admin' => 0.0, 'currency' => 'IDR'],
                    ],
                    [
                        'nama' => 'AC Type 2',
                        'daya_kw' => 7.0,
                        'jumlah' => 1,
                        'status' => 'charging',
                        'tarif' => ['harga_per_kwh' => 2475.0, 'biaya_admin' => 0.0, 'currency' => 'IDR'],
                    ],
                ],
                'cazgo' => [
                    'server_id' => '11c4df6c-5b3f-11f1-a29f-bc2411d7a0c5',
                    'sub_district' => 'Cipinang Cempedak',
                    'district' => 'Jatinegara',
                    'charger_ac_count' => 2,
                    'charger_dc_count' => 0,
                    'is_favourite' => false,
                    'facilities' => [],
                    'images' => [],
                    'charger_list' => [
                        ['id' => 'ch-1', 'crg_name' => 'THA #1', 'crg_type' => 'AC', 'crg_current' => 7, 'crg_current_unit' => 'kw', 'crg_status' => 'stand_by', 'api_status' => 'available', 'price' => 2475],
                        ['id' => 'ch-2', 'crg_name' => 'THA #2', 'crg_type' => 'AC', 'crg_current' => 7, 'crg_current_unit' => 'kw', 'crg_status' => 'in_use', 'api_status' => 'charging', 'price' => 2475],
                    ],
                ],
            ],
            [
                'source' => 'cazgo',
                'external_id' => '99ff03bb-c868-4bc2-927c-f4ddb9d82f1e',
                'nama' => 'The Flavor Bliss',
                'alamat' => 'Jl. Alam Sutera Boulevard, Serpong, Tangerang Selatan, 15325',
                'kota' => 'Tangerang',
                'provinsi' => null,
                'kode_pos' => '15325',
                'lat' => -6.2433233,
                'lng' => 106.6517422,
                'operator' => 'Cazgo',
                'status' => 'Dalam Layanan',
                'jumlah_poin' => 6,
                'konektor' => [
                    [
                        'nama' => 'AC Type 2',
                        'daya_kw' => 7.0,
                        'jumlah' => 6,
                        'status' => 'available',
                        'tarif' => ['harga_per_kwh' => 2475.0, 'biaya_admin' => 0.0, 'currency' => 'IDR'],
                    ],
                ],
            ],
            [
                'source' => 'cazgo',
                'external_id' => 'a0567aef-f76c-4b40-9447-8efa01629296',
                'nama' => 'PLN Technology Institute',
                'alamat' => 'Menara PLN, Duri Kosambi, Cengkareng, Jakarta Barat, 11750',
                'kota' => 'Jakarta Barat',
                'lat' => -6.166005698975659,
                'lng' => 106.72540728466149,
                'operator' => 'Cazgo',
                'status' => null,
                'jumlah_poin' => null,
                'konektor' => [],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        Provider::query()->create(['name' => 'Cazgo', 'status' => 1]);
    }

    public function test_ingest_cazgo_menerima_lokasi_aktif_dan_melewati_tanpa_charger_saat_hydrate(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/cazgo-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('import.imported', 3)
            ->assertJsonPath('hydrate.processed', 3)
            ->assertJsonPath('hydrate.created', 2)
            ->assertJsonPath('hydrate.skipped', 1);

        $this->assertSame(3, ProviderPoint::where('source', 'cazgo')->count());
        $this->assertSame(2, ChargingStation::where('source', 'cazgo')->count());

        $hive = ChargingStation::query()
            ->where('source', 'cazgo')
            ->where('source_station_id', '9f1440b7-981f-4a52-b95d-42e7f94d8ecb')
            ->firstOrFail();
        $this->assertSame('Cazgo', $hive->provider_name);
        $this->assertSame(2, $hive->total_konektor);
        $this->assertSame('available', $hive->availability_level);
        $this->assertSame(1, $hive->available_count);
        $this->assertSame(1, $hive->charging_count);
    }

    public function test_serving_menyertakan_lokasi_cazgo(): void
    {
        app(\App\Services\ProviderSnapshotSyncService::class, ['source' => 'cazgo'])
            ->sync(self::SNAPSHOT);

        $this->assertContains('cazgo', \App\Services\CanonicalStationHydrateService::SOURCES_FETCH);
        $sources = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('cazgo', $sources);
    }

    public function test_reimport_snapshot_cazgo_idempoten(): void
    {
        $service = app(\App\Services\ProviderSnapshotSyncService::class, ['source' => 'cazgo']);
        $service->sync(self::SNAPSHOT);
        $service->sync(self::SNAPSHOT);

        $this->assertSame(3, ProviderPoint::where('source', 'cazgo')->count());
        $this->assertSame(2, ChargingStation::where('source', 'cazgo')->count());
    }
}
