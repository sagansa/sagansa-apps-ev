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
 * MyPertamina — konsumen ketujuh jalur generik provider snapshot (standar
 * HVT 2026-12-14, pola starvo). Beda dengan konsumen lain: snapshot API
 * MyPertamina multi-brand (brandName = jaringan pengelola tiap SPKLU),
 * dan keputusan 2026-12-14 hanya titik operator PERTAMINA yang di-ingest —
 * brand lain (CAZGO/VOLTRON/IGREEN+/SSK/STARVO/SPBU) dibuang filter
 * spklu.provider_source_operator_filters SEBELUM gate (counter `excluded`).
 * Operator fetcher "PERTAMINA" (kapital) memakai alias migrasi → provider
 * resmi "Pertamina" (era CSV master) — auto-create tidak terpicu.
 */
class MyPertaminaGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-12-14T01:00:00Z', 'jumlah' => 4],
        'points' => [
            [
                'source' => 'mypertamina', 'external_id' => 'SPKLU_CKN',
                'nama' => 'SPKLU SPBU Pertamina Cikini', 'lat' => -6.1944, 'lng' => 106.8419,
                'alamat' => 'SPBU Pertamina 34-703, Jl. Cikini Raya', 'kota' => 'Jakarta Pusat',
                'provinsi' => 'DKI Jakarta', 'operator' => 'PERTAMINA', 'status' => 'Available',
                'jumlah_poin' => 2,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 50.0, 'jumlah' => 1, 'status' => 'Available'],
                    ['nama' => 'AC', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'In use'],
                ],
            ],
            [
                'source' => 'mypertamina', 'external_id' => 'SPKLU_DAAN',
                'nama' => 'SPKLU SPBU Pertamina Daan Mogot', 'lat' => -6.15897, 'lng' => 106.69286,
                'alamat' => 'SPBU Pertamina 31-118-03, Jalan Daan Mogot', 'kota' => 'Jakarta Barat',
                'provinsi' => 'DKI Jakarta', 'operator' => 'PERTAMINA', 'status' => 'Available',
                'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 50.0, 'jumlah' => 1, 'status' => 'Available'],
                ],
            ],
            // Brand di luar allowlist — dibuang filter (keputusan 2026-12-14):
            // sudah tercakup snapshot provider masing-masing.
            [
                'source' => 'mypertamina', 'external_id' => 'SPKLU_VLT',
                'nama' => 'SPKLU Voltron Cempaka', 'lat' => -6.175, 'lng' => 106.83,
                'alamat' => 'Jl. Cempaka Putih', 'kota' => 'Jakarta Pusat',
                'provinsi' => 'DKI Jakarta', 'operator' => 'VOLTRON', 'status' => 'Available',
                'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 60.0, 'jumlah' => 1, 'status' => 'Available'],
                ],
            ],
            [
                'source' => 'mypertamina', 'external_id' => 'SPKLU_CZG',
                'nama' => 'SPKLU Cazgo Meruya', 'lat' => -6.215, 'lng' => 106.73,
                'alamat' => 'Jl. Meruya Utara', 'kota' => 'Jakarta Barat',
                'provinsi' => 'DKI Jakarta', 'operator' => 'CAZGO', 'status' => 'Available',
                'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 30.0, 'jumlah' => 1, 'status' => 'Available'],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        // Paritas production: provider "Pertamina" sudah ada (era CSV master).
        Provider::query()->create(['name' => 'Pertamina', 'status' => 1]);
        // Alias 'pertamina' → 'Pertamina' dijamin migrasi seed
        // seed_provider_aliases_mypertamina (RefreshDatabase menjalankannya).
    }

    public function test_ingest_mypertamina_hanya_pertamina_diterima(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/mypertamina-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 2);
        $response->assertJsonPath('import.excluded', 2);
        $response->assertJsonPath('import.jumlah', 2);
        $response->assertJsonPath('hydrate.created', 2);

        $this->assertSame(2, ProviderPoint::where('source', 'mypertamina')->count());
        $this->assertSame(
            ['PERTAMINA', 'PERTAMINA'],
            ProviderPoint::where('source', 'mypertamina')->orderBy('id')->pluck('operator')->all()
        );
        $this->assertSame(2, ChargingStation::where('source', 'mypertamina')->count());
    }

    public function test_hydrate_alias_pertamina_tanpa_auto_create(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'mypertamina'])
            ->sync(self::SNAPSHOT);

        // Operator "PERTAMINA" lewat alias migrasi → provider existing
        // terpakai, auto-create TIDAK terpicu, tidak ada duplikat.
        $this->assertSame(1, Provider::query()->where('name', 'Pertamina')->count());

        $station = ChargingStation::query()
            ->where('source', 'mypertamina')
            ->where('source_station_id', 'SPKLU_CKN')
            ->first();
        $this->assertNotNull($station);
        $this->assertSame('Pertamina', $station->provider_name);
        $this->assertSame('Pertamina', $station->nama_badan_usaha);
        $this->assertNotNull($station->provider_id);
        // Konektor "Available" terhitung (paritas HVT/starvo).
        $this->assertSame('available', $station->availability_level);
    }

    public function test_snapshot_semua_di_luar_allowlist_ditolak_data_utuh(): void
    {
        $layanan = app(ProviderSnapshotSyncService::class, ['source' => 'mypertamina']);
        $layanan->sync(self::SNAPSHOT);

        $hanyaVoltron = ['metadata' => ['diambil_pada' => '2026-12-14T02:00:00Z', 'jumlah' => 1],
            'points' => [self::SNAPSHOT['points'][2]]];

        // Fail-safe: bila brand upstream berubah ejaan (filter hasil 0),
        // import ditolak — dataset PERTAMINA yang aktif tidak tersentuh.
        $response = $this->postJson('/api/v1/internal/spklu/mypertamina-import', $hanyaVoltron, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);
        $response->assertStatus(422);

        $this->assertSame(2, ProviderPoint::where('source', 'mypertamina')->count());
        $this->assertSame(2, ChargingStation::where('source', 'mypertamina')->count());
    }

    public function test_serving_menyertakan_sumber_mypertamina(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'mypertamina'])
            ->sync(self::SNAPSHOT);

        $this->assertContains('mypertamina', CanonicalStationHydrateService::SOURCES_FETCH);

        $sumber = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('mypertamina', $sumber);
    }

    public function test_reimport_idempoten(): void
    {
        $layanan = app(ProviderSnapshotSyncService::class, ['source' => 'mypertamina']);
        $layanan->sync(self::SNAPSHOT);
        $hasil = $layanan->sync(self::SNAPSHOT);

        $this->assertSame(2, $hasil['import']['updated']);
        $this->assertSame(0, $hasil['import']['pruned']);
        $this->assertSame(2, ProviderPoint::where('source', 'mypertamina')->count());
        $this->assertSame(2, ChargingStation::where('source', 'mypertamina')->count());
    }

    public function test_source_lain_tanpa_filter_tidak_berubah_perilaku(): void
    {
        // Regresi: hanya source yang terdaftar di provider_source_operator_filters
        // yang difilter — starvo (tanpa allowlist) tetap menerima semua operator.
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        Provider::query()->create(['name' => 'Starvo', 'status' => 1]);
        $campur = [
            'metadata' => ['diambil_pada' => '2026-12-14T01:00:00Z', 'jumlah' => 2],
            'points' => [
                ['source' => 'starvo', 'external_id' => '12', 'nama' => 'Starvo Hub',
                    'lat' => -6.23, 'lng' => 106.83, 'alamat' => 'Jl. Kuningan', 'kota' => 'Jakarta',
                    'provinsi' => null, 'operator' => 'Starvo', 'status' => 'Buka', 'jumlah_poin' => 1,
                    'konektor' => [['nama' => 'CCS2', 'daya_kw' => 50.0, 'jumlah' => 1, 'status' => 'Available']]],
                ['source' => 'starvo', 'external_id' => '13', 'nama' => 'Starvo Reseller',
                    'lat' => -6.24, 'lng' => 106.84, 'alamat' => 'Jl. Sudirman', 'kota' => 'Jakarta',
                    'provinsi' => null, 'operator' => 'RESELLER A', 'status' => 'Buka', 'jumlah_poin' => 1,
                    'konektor' => [['nama' => 'AC', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'Available']]],
            ],
        ];
        $hasil = app(ProviderSnapshotSyncService::class, ['source' => 'starvo'])->sync($campur);

        $this->assertSame(0, $hasil['import']['excluded']);
        $this->assertSame(2, ProviderPoint::where('source', 'starvo')->count());
    }
}
