<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\Provider;
use App\Models\ProviderPoint;
use App\Services\CanonicalStationHydrateService;
use App\Support\SpkluServing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MyWulingGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-16T04:16:41Z', 'jumlah' => 5],
        'points' => [
            [
                'source' => 'mywuling', 'external_id' => 'dealer-str',
                'nama' => 'Wuling Cikarang', 'lat' => -6.337738, 'lng' => 107.153507,
                'alamat' => 'Jl. Sriwijaya No. 20', 'operator' => 'Wuling',
                'jumlah_poin' => 1, 'konektor' => [['nama' => 'GBT', 'daya_kw' => 7.0, 'jumlah' => 1]],
                'mywuling' => ['charging_sort' => '2', 'sort_name' => null],
            ],
            [
                'source' => 'mywuling', 'external_id' => 'dealer-int',
                'nama' => 'Wuling Bogor', 'lat' => -6.5754, 'lng' => 106.8072,
                'alamat' => 'Jl. Raya Pajajaran', 'operator' => 'Wuling',
                'jumlah_poin' => 1, 'konektor' => [['nama' => 'GBT', 'daya_kw' => 7.0, 'jumlah' => 1]],
                'mywuling' => ['charging_sort' => 2, 'sort_name' => 'Dealer'],
            ],
            [
                'source' => 'mywuling', 'external_id' => 'ev-power',
                'nama' => 'Wuling Center-DC', 'lat' => -6.244, 'lng' => 106.781,
                'alamat' => 'Jl. Sultan Iskandar Muda', 'operator' => 'Wuling',
                'jumlah_poin' => 1, 'konektor' => [['nama' => 'CCS2', 'daya_kw' => 60.0, 'jumlah' => 1]],
                'mywuling' => ['charging_sort' => '1'],
            ],
            [
                'source' => 'mywuling', 'external_id' => 'public',
                'nama' => 'SPKLU PLN UP3 Jatinegara', 'lat' => -6.221, 'lng' => 106.868454,
                'alamat' => 'Jl. Jatinegara Timur No. 75', 'operator' => 'Wuling',
                'jumlah_poin' => 1, 'konektor' => [['nama' => 'Type2', 'daya_kw' => 7.0, 'jumlah' => 1]],
                'mywuling' => ['charging_sort' => '4'],
            ],
            [
                'source' => 'mywuling', 'external_id' => 'unknown-category',
                'nama' => 'Unknown category', 'lat' => -6.2, 'lng' => 106.8,
                'alamat' => 'Jakarta', 'operator' => 'Wuling',
                'jumlah_poin' => 1, 'konektor' => [['nama' => 'Type2', 'daya_kw' => 7.0, 'jumlah' => 1]],
                'mywuling' => [],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        Provider::query()->create(['name' => 'Wuling', 'status' => 1]);
    }

    public function test_ingest_mywuling_hanya_menerima_kategori_dealer(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/mywuling-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 2);
        $response->assertJsonPath('import.excluded', 3);
        $response->assertJsonPath('import.jumlah', 2);
        $response->assertJsonPath('hydrate.created', 2);

        $this->assertSame(
            ['dealer-int', 'dealer-str'],
            ProviderPoint::query()->where('source', 'mywuling')->orderBy('external_id')->pluck('external_id')->all()
        );
        $this->assertSame(2, ChargingStation::query()->where('source', 'mywuling')->count());
        $this->assertContains('mywuling', CanonicalStationHydrateService::SOURCES_FETCH);
        $this->assertContains('mywuling', SpkluServing::baseQuery()->get()->pluck('source')->unique()->all());
    }

    public function test_snapshot_tanpa_dealer_ditolak_tanpa_menghapus_data_aktif(): void
    {
        $this->postJson('/api/v1/internal/spklu/mywuling-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        $tanpaDealer = self::SNAPSHOT;
        $tanpaDealer['points'] = array_values(array_filter(
            self::SNAPSHOT['points'],
            fn (array $point): bool => ($point['mywuling']['charging_sort'] ?? null) !== 2
                && ($point['mywuling']['charging_sort'] ?? null) !== '2'
        ));

        $this->postJson('/api/v1/internal/spklu/mywuling-import', $tanpaDealer, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422)
            ->assertJsonPath('status', 'error');

        $this->assertSame(2, ProviderPoint::query()->where('source', 'mywuling')->count());
        $this->assertSame(2, ChargingStation::query()->where('source', 'mywuling')->count());
    }
}
