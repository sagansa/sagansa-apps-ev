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
 * RheCharge lewat jalur ingest generik provider_points (spec
 * docs/superpowers/specs/2026-12-20-rhecharge-generic-ingest-design.md).
 *
 * Fixture = hasil live tools/fetch_rhecharge.py 2026-12-20 (blob rhecharge
 * diringkas): 8 unit charger — satu unit = satu titik, external_id =
 * serialNumber OCPP — 11 gun (5 AC Type 2 22 kW + 6 CCS2 40 kW). Unit mati
 * lama "Sipin RheCharge 2 - Old" (heartbeat 392 hari) dikecualikan fetcher
 * dan hanya tercatat di metadata.dikecualikan — tidak pernah masuk payload.
 */
class RhechargeGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => [
            'sumber' => 'RheCharge (system.rhecharge.net)',
            'api' => 'https://system.rhecharge.net/api/mobile/chargers/connected',
            'diambil_pada' => '2026-12-20T01:35:45Z',
            'jumlah' => 8,
            'jumlah_dengan_koordinat' => 8,
            'metode' => 'api-login bearer Firebase (decompile APK 2.1.0)',
            'dikecualikan' => [
                [
                    'external_id' => '243700000400',
                    'nama' => 'Sipin RheCharge 2 - Old',
                    'lat' => -1.6222110854175775,
                    'lng' => 103.5511240544796,
                    'alasan' => 'offline, heartbeat terakhir 392 hari lalu',
                ],
            ],
        ],
        'points' => [
            [
                'source' => 'rhecharge',
                'external_id' => '243700000253',
                'nama' => 'Sipin RheCharge 1',
                'lat' => -1.6073853429901694,
                'lng' => 103.59887004681158,
                'alamat' => 'Jl. Sumantri Brojonegoro No.8, Solok Sipin / Payo Lebar, Kota Jambi',
                'kota' => 'Jambi',
                'provinsi' => null,
                'kode_pos' => null,
                'operator' => 'RheCharge',
                'status' => 'offline',
                'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'AC Type 2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'offline', 'tarif' => ['harga_per_kwh' => 2860.0, 'biaya_admin' => 1000.0, 'currency' => 'IDR']],
                ],
                'rhecharge' => [
                    'status_mentah' => 'Faulted',
                    'is_stale' => false,
                    'biaya_admin_tipe' => 'flatPerSession',
                    'premium_parking_fee' => null,
                    'jam_operasional' => '06:00–23:00',
                ],
            ],
            [
                'source' => 'rhecharge',
                'external_id' => '7770000000703',
                'nama' => 'Santika Pasirkaliki RheCharge',
                'lat' => -6.910208,
                'lng' => 107.59799,
                'alamat' => 'Jl. Pasir Kaliki No.78, Pasir Kaliki, Kec. Cicendo, Kota Bandung, Jawa Barat 40171',
                'kota' => 'Bandung',
                'provinsi' => 'Jawa Barat',
                'kode_pos' => '40171',
                'operator' => 'RheCharge',
                'status' => 'offline',
                'jumlah_poin' => 2,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 40.0, 'jumlah' => 2, 'status' => 'offline', 'tarif' => ['harga_per_kwh' => 2860.0, 'biaya_admin' => 1000.0, 'currency' => 'IDR']],
                ],
                'rhecharge' => [
                    'status_mentah' => 'Unavailable',
                    'is_stale' => false,
                    'biaya_admin_tipe' => 'flatPerSession',
                ],
            ],
            [
                'source' => 'rhecharge',
                'external_id' => '243700000058',
                'nama' => 'Wiltop RheCharge 1',
                'lat' => -1.5889193925768728,
                'lng' => 103.61601801037322,
                'alamat' => 'Jl. Sultan Thaha No.17, Ps. Jambi, Kec. Ps. Jambi, Kota Jambi, Jambi 36123',
                'kota' => 'Jambi',
                'provinsi' => 'Jambi',
                'kode_pos' => '36123',
                'operator' => 'RheCharge',
                'status' => 'Dalam Layanan',
                'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'AC Type 2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'available', 'tarif' => ['harga_per_kwh' => 2860.0, 'biaya_admin' => 1000.0, 'currency' => 'IDR']],
                ],
                'rhecharge' => [
                    'status_mentah' => 'Available',
                    'is_stale' => false,
                    'biaya_admin_tipe' => 'flatPerSession',
                    'premium_parking_fee' => 50000.0,
                    'jam_operasional' => '08:00–22:00',
                ],
            ],
            [
                'source' => 'rhecharge',
                'external_id' => '243700000432',
                'nama' => 'Chery RheCharge 1',
                'lat' => -1.6303265397798272,
                'lng' => 103.60317228316482,
                'alamat' => 'Jl. Pangeran Hidayat No.Kav III, Paal Lima / Suka Karya, Kec. Kota Baru, Kota Jambi',
                'kota' => 'Jambi',
                'provinsi' => null,
                'kode_pos' => null,
                'operator' => 'RheCharge',
                'status' => 'Dalam Layanan',
                'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'AC Type 2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'available', 'tarif' => ['harga_per_kwh' => 1.0, 'biaya_admin' => 1000.0, 'currency' => 'IDR']],
                ],
                'rhecharge' => [
                    'status_mentah' => 'Available',
                    'is_stale' => false,
                    'biaya_admin_tipe' => 'flatPerSession',
                    'jam_operasional' => '08:00–17:00',
                ],
            ],
            [
                'source' => 'rhecharge',
                'external_id' => '243700000344',
                'nama' => 'el Hotel Jakarta RheCharge',
                'lat' => -6.152657610850598,
                'lng' => 106.89628991143624,
                'alamat' => 'Jl. Raya Gading Kirana No.Kav. 1, RT.18/RW.8, Klp. Gading Bar., Kec. Klp. Gading, Jakarta Utara, DKI Jakarta 14240',
                'kota' => 'Jakarta',
                'provinsi' => 'DKI Jakarta',
                'kode_pos' => '14240',
                'operator' => 'RheCharge',
                'status' => 'Dalam Layanan',
                'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'AC Type 2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'available', 'tarif' => ['harga_per_kwh' => 2860.0, 'biaya_admin' => 1000.0, 'currency' => 'IDR']],
                ],
                'rhecharge' => [
                    'status_mentah' => 'Available',
                    'is_stale' => false,
                    'biaya_admin_tipe' => 'flatPerSession',
                ],
            ],
            [
                'source' => 'rhecharge',
                'external_id' => '243700000418',
                'nama' => 'Sipin RheCharge 2',
                'lat' => -1.6073853429901694,
                'lng' => 103.59887004681158,
                'alamat' => 'Jl. Sumantri Brojonegoro No.8, Solok Sipin / Payo Lebar, Kota Jambi',
                'kota' => 'Jambi',
                'provinsi' => null,
                'kode_pos' => null,
                'operator' => 'RheCharge',
                'status' => 'Dalam Layanan',
                'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'AC Type 2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'available', 'tarif' => ['harga_per_kwh' => 2860.0, 'biaya_admin' => 1000.0, 'currency' => 'IDR']],
                ],
                'rhecharge' => [
                    'status_mentah' => 'Available',
                    'is_stale' => false,
                    'biaya_admin_tipe' => 'flatPerSession',
                ],
            ],
            [
                'source' => 'rhecharge',
                'external_id' => '7770000000701',
                'nama' => 'WTC RheCharge DC',
                'lat' => -1.5892516373727315,
                'lng' => 103.61534458026495,
                'alamat' => 'Jl. Sultan Thaha No.17, Ps. Jambi, Kec. Ps. Jambi, Kota Jambi, Jambi 36123',
                'kota' => 'Jambi',
                'provinsi' => 'Jambi',
                'kode_pos' => '36123',
                'operator' => 'RheCharge',
                'status' => 'Dalam Layanan',
                'jumlah_poin' => 2,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 40.0, 'jumlah' => 2, 'status' => 'available', 'tarif' => ['harga_per_kwh' => 2860.0, 'biaya_admin' => 1000.0, 'currency' => 'IDR']],
                ],
                'rhecharge' => [
                    'status_mentah' => 'Available',
                    'is_stale' => false,
                    'biaya_admin_tipe' => 'flatPerSession',
                    'premium_parking_fee' => null,
                    'jam_operasional' => '08:00–22:00',
                ],
            ],
            [
                'source' => 'rhecharge',
                'external_id' => '7770000000702',
                'nama' => 'el Hotel Bandung RheCharge',
                'lat' => -6.916600619818259,
                'lng' => 107.6104165156705,
                'alamat' => 'Jl. Merdeka No.2, Braga, Kec. Sumur Bandung, Kota Bandung, Jawa Barat 40111',
                'kota' => 'Bandung',
                'provinsi' => 'Jawa Barat',
                'kode_pos' => '40111',
                'operator' => 'RheCharge',
                'status' => 'Dalam Layanan',
                'jumlah_poin' => 2,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 40.0, 'jumlah' => 2, 'status' => 'available', 'tarif' => ['harga_per_kwh' => 2860.0, 'biaya_admin' => 1000.0, 'currency' => 'IDR']],
                ],
                'rhecharge' => [
                    'status_mentah' => 'Available',
                    'is_stale' => false,
                    'biaya_admin_tipe' => 'flatPerSession',
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        Provider::query()->create(['name' => 'RheCharge', 'status' => 1]);
    }

    public function test_ingest_rhecharge_menerima_delapan_unit_dan_menghidrasi_semua(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/rhecharge-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('import.imported', 8)
            ->assertJsonPath('import.pruned', 0)
            ->assertJsonPath('hydrate.processed', 8)
            ->assertJsonPath('hydrate.created', 8)
            ->assertJsonPath('hydrate.skipped', 0)
            ->assertJsonPath('hydrate.pruned', 0);

        $this->assertSame(8, ProviderPoint::where('source', 'rhecharge')->count());
        $this->assertSame(8, ChargingStation::where('source', 'rhecharge')->count());

        // Unit mati lama hanya tercatat di metadata — tidak pernah masuk staging.
        $this->assertSame(0, ProviderPoint::where('source', 'rhecharge')
            ->where('external_id', '243700000400')
            ->count());
    }

    public function test_kanonik_memetakan_tipe_daya_dan_availability(): void
    {
        $this->postJson('/api/v1/internal/spklu/rhecharge-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        // DC 40 kW, 2 gun tersedia.
        $wtc = $this->stasiun('7770000000701');
        $this->assertSame('RheCharge', $wtc->provider_name);
        $this->assertSame('RheCharge', $wtc->nama_badan_usaha);
        $this->assertSame(1, $wtc->total_charger);
        $this->assertSame(2, $wtc->total_konektor);
        $this->assertSame('available', $wtc->availability_level);
        $this->assertSame(2, $wtc->available_count);
        $this->assertSame('Fast Charging', $wtc->type_charge);

        // AC 22 kW yang tersedia.
        $sipin2 = $this->stasiun('243700000418');
        $this->assertSame('available', $sipin2->availability_level);
        $this->assertSame('Medium Charging', $sipin2->type_charge);

        // Unit terpasang tetapi konektornya mati (Faulted) — tetap tayang sebagai offline.
        $sipin1 = $this->stasiun('243700000253');
        $this->assertSame('offline', $sipin1->availability_level);
        $this->assertSame(0, $sipin1->available_count);
        $this->assertSame('Medium Charging', $sipin1->type_charge);

        // Provider existing dipakai — tidak ada auto-create ganda.
        $this->assertSame(1, Provider::query()->count());
    }

    public function test_tarif_tidak_disajikan_tetapi_tersimpan_di_raw_payload(): void
    {
        $this->postJson('/api/v1/internal/spklu/rhecharge-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        $wtc = $this->stasiun('7770000000701');

        // Keputusan pemilik: jalur generik tidak mengisi tarif ke serving.
        $this->assertNull($wtc->harga_pengisian);
        $this->assertNull($wtc->harga_layanan);
        $this->assertNull($wtc->tarif);

        // Tarif asli tetap utuh di raw_payload untuk pengayaan menyusul.
        $this->assertSame('flatPerSession', $wtc->raw_payload['rhecharge']['biaya_admin_tipe']);
        $this->assertSame(2860.0, (float) $wtc->raw_payload['konektor'][0]['tarif']['harga_per_kwh']);
        $this->assertSame(1000.0, (float) $wtc->raw_payload['konektor'][0]['tarif']['biaya_admin']);
    }

    public function test_serving_menyertakan_lokasi_rhecharge(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'rhecharge'])
            ->sync(self::SNAPSHOT);

        $this->assertContains('rhecharge', CanonicalStationHydrateService::SOURCES_FETCH);
        $sources = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('rhecharge', $sources);
    }

    public function test_reimport_snapshot_rhecharge_idempoten(): void
    {
        $service = app(ProviderSnapshotSyncService::class, ['source' => 'rhecharge']);
        $service->sync(self::SNAPSHOT);
        $kedua = $service->sync(self::SNAPSHOT);

        $this->assertSame(0, $kedua['import']['imported']);
        $this->assertSame(8, $kedua['import']['updated']);
        $this->assertSame(8, $kedua['hydrate']['unchanged']);
        $this->assertSame(0, $kedua['hydrate']['created']);
        $this->assertSame(0, $kedua['hydrate']['chargers']);

        $this->assertSame(8, ProviderPoint::where('source', 'rhecharge')->count());
        $this->assertSame(8, ChargingStation::where('source', 'rhecharge')->count());
    }

    public function test_unit_yang_hilang_dari_snapshot_dipruned(): void
    {
        $service = app(ProviderSnapshotSyncService::class, ['source' => 'rhecharge']);
        $service->sync(self::SNAPSHOT);

        // Santika Pasirkaliki tidak lagi muncul di API → replace-semantics.
        $ketiga = $service->sync($this->snapshotTanpa('7770000000703'));

        $this->assertSame(1, $ketiga['import']['pruned']);
        $this->assertSame(7, $ketiga['hydrate']['unchanged']);
        $this->assertSame(1, $ketiga['hydrate']['pruned']);

        $this->assertSame(7, ProviderPoint::where('source', 'rhecharge')->count());
        $this->assertSame(7, ChargingStation::where('source', 'rhecharge')->count());
        $this->assertSame(0, ChargingStation::where('source', 'rhecharge')
            ->where('source_station_id', '7770000000703')
            ->count());
    }

    public function test_gate_menolak_snapshot_menyusut_lebih_dari_20_persen(): void
    {
        $service = app(ProviderSnapshotSyncService::class, ['source' => 'rhecharge']);
        $service->sync(self::SNAPSHOT);

        // Baseline 8 → lantai gate floor(8 × 0.8) = 6. Lima titik ditolak.
        $lima = $this->postJson(
            '/api/v1/internal/spklu/rhecharge-import',
            $this->snapshotTanpa('7770000000701', '7770000000702', '7770000000703'),
            ['Authorization' => 'Bearer rahasia-ingest'],
        );
        $lima->assertStatus(422)->assertJsonPath('message', 'snapshot ditolak');

        $this->assertSame(8, ProviderPoint::where('source', 'rhecharge')->count());
        $this->assertSame(8, ChargingStation::where('source', 'rhecharge')->count());

        // Enam titik = tepat di lantai → diterima.
        $this->postJson(
            '/api/v1/internal/spklu/rhecharge-import',
            $this->snapshotTanpa('7770000000701', '7770000000702'),
            ['Authorization' => 'Bearer rahasia-ingest'],
        )->assertOk()->assertJsonPath('import.pruned', 2);
    }

    public function test_operator_kosong_memakai_default_operator_rhecharge(): void
    {
        // Tanpa field operator, operator default per-source harus dipakai —
        // bukan auto-create Provider bernama slug "rhecharge".
        $snapshot = self::SNAPSHOT;
        foreach ($snapshot['points'] as &$point) {
            unset($point['operator']);
        }
        unset($point);

        $this->postJson('/api/v1/internal/spklu/rhecharge-import', $snapshot, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        $this->assertSame(1, Provider::query()->count());
        $this->assertSame(8, ChargingStation::where('source', 'rhecharge')
            ->where('provider_name', 'RheCharge')
            ->count());
    }

    private function stasiun(string $externalId): ChargingStation
    {
        return ChargingStation::query()
            ->where('source', 'rhecharge')
            ->where('source_station_id', $externalId)
            ->firstOrFail();
    }

    /** Snapshot tanpa unit tertentu — metadata.jumlah ikut disesuaikan. */
    private function snapshotTanpa(string ...$externalIds): array
    {
        $snapshot = self::SNAPSHOT;
        $snapshot['points'] = array_values(array_filter(
            $snapshot['points'],
            fn (array $point) => ! in_array($point['external_id'], $externalIds, true)
        ));
        $snapshot['metadata']['jumlah'] = count($snapshot['points']);

        return $snapshot;
    }
}
