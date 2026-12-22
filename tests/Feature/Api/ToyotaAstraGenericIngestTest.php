<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\Provider;
use App\Models\ProviderPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ToyotaAstraGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => [
            'sumber' => 'Toyota Charging Stations (https://itstimeforeveryone.toyota.astra.co.id/charging-station)',
            'diambil_pada' => '2026-12-02T00:42:02Z',
            'jumlah' => 3,
        ],
        'points' => [
            [
                'source' => 'toyota_astra',
                'external_id' => '96',
                'nama' => 'Nasmoco Majapahit (UFC)',
                'lat' => -7.010031573289605,
                'lng' => 110.47004964307841,
                'alamat' => 'Jl. Brigjen Sudiarto Jl. Majapahit No.Km.4, RT.3/RW.3, Pedurungan Lor, Kec. Pedurungan, Kota Semarang, Jawa Tengah 50192',
                'kota' => 'Semarang',
                'provinsi' => 'JAWA TENGAH',
                'kode_pos' => null,
                'operator' => 'Toyota Charging Stations',
                'konektor' => [],
                'status' => null,
                'jumlah_poin' => null,
                'kualitas_data' => null,
                'dibuat' => null,
                'update_terakhir' => null,
                'verifikasi_terakhir' => null,
                'url' => 'https://maps.app.goo.gl/tbZYp6fNc1A8L9nm7',
                'toyota' => [
                    'type' => 'ultra_fast',
                    'phone' => '(024) 6722872 (Hunting)',
                    'fax' => '(024) 6722870',
                    'website' => 'https://www.nasmoco.co.id/',
                    'tradein_url' => 'https://tradein.toyota.astra.co.id/',
                    'liveshowroom_url' => null,
                    'toss_url' => null,
                ],
            ],
            [
                'source' => 'toyota_astra',
                'external_id' => '117',
                'nama' => '23 Paskal Hypersquare (Lobby Hejo)',
                'lat' => -6.9152215,
                'lng' => 107.5955218,
                'alamat' => 'Jl. Kebon Jati No.196, Kb. Jeruk, Kec. Andir, Kota Bandung, Jawa Barat 40181',
                'kota' => 'Bandung',
                'provinsi' => 'JAWA BARAT',
                'kode_pos' => null,
                'operator' => 'Toyota Charging Stations',
                'konektor' => [],
                'status' => null,
                'jumlah_poin' => null,
                'kualitas_data' => null,
                'dibuat' => null,
                'update_terakhir' => null,
                'verifikasi_terakhir' => null,
                'url' => 'https://maps.app.goo.gl/cw7z2nyH7aReeo1a6',
                'toyota' => [
                    'type' => 'fast',
                    'phone' => null,
                    'fax' => null,
                    'website' => '-',
                    'tradein_url' => null,
                    'liveshowroom_url' => null,
                    'toss_url' => null,
                ],
            ],
            [
                'source' => 'toyota_astra',
                'external_id' => '70',
                'nama' => 'Dunia Barusa Banda Aceh (UFC)',
                'lat' => 5.542720294436405,
                'lng' => 95.33024,
                'alamat' => 'Jl. DR. Mr. Teuku H. T. Muhammad Hasan No. 8, Kec. Lueng Bata,Kab. Banda Aceh, NAD',
                'kota' => 'Banda Aceh',
                'provinsi' => 'ACEH',
                'kode_pos' => null,
                'operator' => 'Toyota Charging Stations',
                'konektor' => [],
                'status' => null,
                'jumlah_poin' => null,
                'kualitas_data' => null,
                'dibuat' => null,
                'update_terakhir' => null,
                'verifikasi_terakhir' => null,
                'url' => 'https://maps.app.goo.gl/zhQqAMgSrwqqBQSJ7',
                'toyota' => [
                    'type' => 'all',
                    'phone' => '(0651) 28999',
                    'fax' => '(0651) 28888',
                    'website' => 'https://www.duniabarusa.co.id/',
                    'tradein_url' => 'https://tradein.toyota.astra.co.id/',
                    'liveshowroom_url' => null,
                    'toss_url' => null,
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        // Sengaja TIDAK men-seed Provider: ingest pertama menjalankan jalur
        // production asli — auto-create via alias seed (migrasi Task 2)
        // menghasilkan nama resmi. Re-import menguji jalur lookup eksisting.
    }

    public function test_ingest_toyota_astra_menerima_katalog(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/toyota_astra-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('import.imported', 3)
            ->assertJsonPath('import.pruned', 0);

        $this->assertSame(3, ProviderPoint::where('source', 'toyota_astra')->count());

        $titik = ProviderPoint::query()
            ->where('source', 'toyota_astra')
            ->where('external_id', '96')
            ->firstOrFail();
        $this->assertSame('Nasmoco Majapahit (UFC)', $titik->nama);
        $this->assertSame('Toyota Charging Stations', $titik->operator);
        $this->assertSame([], $titik->konektor);
        $this->assertSame('ultra_fast', $titik->raw_payload['toyota']['type']);
    }

    public function test_token_salah_atau_hilang_401(): void
    {
        $this->postJson('/api/v1/internal/spklu/toyota_astra-import', self::SNAPSHOT)
            ->assertStatus(401);
        $this->postJson('/api/v1/internal/spklu/toyota_astra-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer token-salah',
        ])->assertStatus(401);
    }

    public function test_source_di_luar_whitelist_422(): void
    {
        $this->postJson('/api/v1/internal/spklu/sumber_hantu-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422);
    }

    public function test_payload_invalid_422(): void
    {
        $rusak = self::SNAPSHOT;
        unset($rusak['points'][1]['external_id']);

        $this->postJson('/api/v1/internal/spklu/toyota_astra-import', $rusak, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertStatus(422);
    }

    public function test_reimport_snapshot_toyota_astra_idempoten(): void
    {
        $service = app(\App\Services\ProviderSnapshotSyncService::class, ['source' => 'toyota_astra']);
        $service->sync(self::SNAPSHOT);
        $service->sync(self::SNAPSHOT);

        $this->assertSame(3, ProviderPoint::where('source', 'toyota_astra')->count());
    }

    public function test_titik_hilang_dari_snapshot_diprune(): void
    {
        $service = app(\App\Services\ProviderSnapshotSyncService::class, ['source' => 'toyota_astra']);
        $service->sync(self::SNAPSHOT);

        $prune = self::SNAPSHOT;
        array_pop($prune['points']); // buang titik terakhir (external_id '70')
        $prune['metadata']['jumlah'] = 2;
        $service->sync($prune);

        $this->assertSame(2, ProviderPoint::where('source', 'toyota_astra')->count());
        $this->assertNull(
            ProviderPoint::query()->where('source', 'toyota_astra')->where('external_id', '70')->first()
        );
    }

    public function test_hydrate_katalog_tanpa_konektor_masuk_kanonik(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/toyota_astra-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk()
            ->assertJsonPath('hydrate.processed', 3)
            ->assertJsonPath('hydrate.created', 3)
            ->assertJsonPath('hydrate.skipped', 0);

        $this->assertSame(3, ChargingStation::where('source', 'toyota_astra')->count());
        // Provider lahir auto-create lewat alias seed dengan nama resmi.
        $this->assertSame(
            1,
            Provider::query()->where('name', 'Toyota Charging Stations')->count()
        );

        $ultra = ChargingStation::query()
            ->where('source', 'toyota_astra')
            ->where('source_station_id', '96')
            ->firstOrFail();
        $this->assertSame('Ultra Fast Charging', $ultra->type_charge);
        $this->assertSame('>50 kW DC', $ultra->watt);
        $this->assertSame('Toyota Charging Stations', $ultra->provider_name);

        $fast = ChargingStation::query()
            ->where('source', 'toyota_astra')
            ->where('source_station_id', '117')
            ->firstOrFail();
        $this->assertNull($fast->type_charge); // "Charging Station" tidak dipetakan
        $this->assertNull($fast->watt);

        $all = ChargingStation::query()
            ->where('source', 'toyota_astra')
            ->where('source_station_id', '70')
            ->firstOrFail();
        $this->assertNull($all->type_charge); // 'all' juga tidak dipetakan

        // Ketiga titik: katalog — tanpa konektor, tanpa charger box anak,
        // availability unknown (bukan offline).
        foreach ([$ultra, $fast, $all] as $st) {
            $this->assertSame(0, $st->total_konektor);
            $this->assertSame(0, $st->total_charger);
            $this->assertSame(0, $st->chargers()->count());
            $this->assertSame('unknown', $st->availability_level);
        }
    }

    public function test_serving_menyertakan_toyota_astra(): void
    {
        app(\App\Services\ProviderSnapshotSyncService::class, ['source' => 'toyota_astra'])
            ->sync(self::SNAPSHOT);

        $this->assertContains(
            'toyota_astra',
            \App\Services\CanonicalStationHydrateService::SOURCES_FETCH
        );
        $sources = \App\Support\SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('toyota_astra', $sources);
    }
}
