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
 * myHyundai Indonesia lewat jalur ingest generik provider_points.
 *
 * Fixture = hasil live tools/fetch_myhyundai.py 2026-12-21 (blob myhyundai
 * diringkas): snapshot lengkap berisi 115 titik — 50 chargepoint (chargePointId
 * terisi, konektor per-gun dari detail chargepoint) + 65 dealer (isDealer,
 * TANPA chargePointId → API list/detail tidak memberi data gun → konektor
 * kosong → hydrate mem-skip, titik dealer tetap di staging). Di fixture ini
 * dua wajah itu diwakili Kota Kasablanka (chargepoint, 4 gun) dan Hyundai
 * Pramuka (dealer, tanpa konektor).
 *
 * Sesi = capture trafik app (login kredensial langsung ditolak untuk akun
 * SSO BlueLink — probe 2026-12-20/21; refresh-token otomatis di fetcher).
 */
class MyhyundaiGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => [
            'sumber' => 'My Hyundai Indonesia (api-myhyundai.hyundaimotor.co.id — Hyundai Motor Indonesia)',
            'api' => 'https://api-myhyundai.hyundaimotor.co.id/ev/api/v1/master/charger/points/nearby',
            'diambil_pada' => '2026-12-21T05:13:39Z',
            'jumlah' => 2,
            'jumlah_dengan_koordinat' => 2,
            'metode' => 'api sesi SSO (capture trafik; kontrak RE APK 1.3.038)',
        ],
        'points' => [
            [
                'source' => 'myhyundai_id',
                'external_id' => '659b571068ff798638703a2e',
                'nama' => 'Kota Kasablanka (Hyundai EV only)',
                'lat' => -6.223864644182441,
                'lng' => 106.84258716770806,
                'alamat' => 'Jl. Raya Casablanca No.88, Menteng Dalam, Kec. Tebet, Kota Jakarta Selatan, Daerah Khusus Ibukota Jakarta 12870',
                'kota' => 'South Jakarta',
                'provinsi' => null,
                'kode_pos' => '12870',
                'operator' => 'My Hyundai EV',
                'status' => 'aktif',
                'jumlah_poin' => 4,
                'konektor' => [
                    ['nama' => 'AC Type 2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'available'],
                    ['nama' => 'AC Type 2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'unknown'],
                    ['nama' => 'DC CCS2', 'daya_kw' => 47.0, 'jumlah' => 1, 'status' => 'available'],
                    ['nama' => 'DC CCS2', 'daya_kw' => 47.0, 'jumlah' => 1, 'status' => 'unknown'],
                ],
                'myhyundai' => [
                    'chargePointId' => '659b571068ff798638703a2e',
                    'isDealer' => false,
                    'dealerId' => null,
                    'place' => 'Pakuwon - Kota Kasablanka (Hyundai EV only)',
                    'floor' => 'B1',
                    'provinceId' => 6,
                    'cityId' => 126,
                    'jam_operasional' => '10:00-22:00',
                    'kwh_limit' => 60.0,
                    'active' => true,
                    'operatif' => true,
                    'charging_boxes' => [
                        ['socketType' => 'TYPE2', 'power' => 22, 'powerUnit' => 'kW', 'count' => 2, 'available' => 1],
                        ['socketType' => 'CCS2', 'power' => 47, 'powerUnit' => 'kW', 'count' => 2, 'available' => 1],
                    ],
                ],
            ],
            [
                'source' => 'myhyundai_id',
                'external_id' => 'a3z2w000000kFrGAAU',
                'nama' => 'Hyundai Pramuka',
                'lat' => -6.191989,
                'lng' => 106.866827,
                'alamat' => 'Jl. Pramuka No.1, Rawamangun, Pulogadung, Jakarta Timur 13220',
                'kota' => 'East Jakarta',
                'provinsi' => null,
                'kode_pos' => '13220',
                'operator' => 'My Hyundai EV',
                'status' => null,
                'jumlah_poin' => null,
                'konektor' => [],
                'myhyundai' => [
                    'chargePointId' => null,
                    'isDealer' => true,
                    'dealerId' => 'a3z2w000000kFrGAAU',
                    'dealerCode' => 'A11AD10412',
                    'dealerType' => '3S',
                    'place' => null,
                    'floor' => null,
                    'provinceId' => null,
                    'cityId' => null,
                    'jam_operasional' => null,
                    'kwh_limit' => null,
                    'active' => true,
                    'operatif' => null,
                    'charging_boxes' => null,
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        Provider::query()->create(['name' => 'My Hyundai EV', 'status' => 1]);
    }

    public function test_ingest_menerima_dua_titik_dan_menghidrasi_chargepoint(): void
    {
        $response = $this->postJson('/api/v1/internal/spklu/myhyundai_id-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('import.imported', 2)
            ->assertJsonPath('import.pruned', 0)
            ->assertJsonPath('hydrate.created', 1)
            ->assertJsonPath('hydrate.skipped', 1);

        $this->assertSame(2, ProviderPoint::where('source', 'myhyundai_id')->count());
        // Dealer tanpa data gun tidak jadi stasiun canonical.
        $this->assertSame(1, ChargingStation::where('source', 'myhyundai_id')->count());
        $this->assertSame(0, ChargingStation::where('source', 'myhyundai_id')
            ->where('source_station_id', 'a3z2w000000kFrGAAU')
            ->count());
    }

    public function test_kanonik_memetakan_tipe_daya_dan_availability(): void
    {
        $this->postJson('/api/v1/internal/spklu/myhyundai_id-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        $kasablanka = $this->stasiun('659b571068ff798638703a2e');
        $this->assertSame('My Hyundai EV', $kasablanka->provider_name);
        $this->assertSame('My Hyundai EV', $kasablanka->nama_badan_usaha);
        // Dua grup gun (grup AC 22 kW, grup DC 47 kW).
        $this->assertSame(2, $kasablanka->total_charger);
        $this->assertSame(4, $kasablanka->total_konektor);
        $this->assertSame(2, $kasablanka->available_count);
        $this->assertSame('available', $kasablanka->availability_level);
        // DC 47 kW menang atas AC 22 kW.
        $this->assertSame('Fast Charging', $kasablanka->type_charge);
    }

    public function test_blob_myhyundai_tersimpan_utuh_di_raw_payload(): void
    {
        $this->postJson('/api/v1/internal/spklu/myhyundai_id-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        $kasablanka = $this->stasiun('659b571068ff798638703a2e');

        // Keputusan pemilik: jalur generik tidak mengisi tarif ke serving.
        $this->assertNull($kasablanka->harga_pengisian);
        $this->assertNull($kasablanka->tarif);

        // Blob asli utuh di raw_payload: chargePointId, grup gun mentah, jam.
        $this->assertSame('659b571068ff798638703a2e', $kasablanka->raw_payload['myhyundai']['chargePointId']);
        $this->assertSame('10:00-22:00', $kasablanka->raw_payload['myhyundai']['jam_operasional']);
        $this->assertSame(60.0, (float) $kasablanka->raw_payload['myhyundai']['kwh_limit']);
        $this->assertSame('TYPE2', $kasablanka->raw_payload['myhyundai']['charging_boxes'][0]['socketType']);
    }

    public function test_serving_menyertakan_lokasi_myhyundai_id(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'myhyundai_id'])
            ->sync(self::SNAPSHOT);

        $this->assertContains('myhyundai_id', CanonicalStationHydrateService::SOURCES_FETCH);
        $sources = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('myhyundai_id', $sources);
    }

    public function test_whitelist_dan_gate_ratio_terdaftar(): void
    {
        $this->assertContains('myhyundai_id', config('spklu.provider_sources_generic'));
        $this->assertSame(0.8, config('spklu.provider_gate_ratios.myhyundai_id'));
    }

    public function test_reimport_snapshot_myhyundai_idempoten(): void
    {
        $service = app(ProviderSnapshotSyncService::class, ['source' => 'myhyundai_id']);
        $service->sync(self::SNAPSHOT);
        $kedua = $service->sync(self::SNAPSHOT);

        $this->assertSame(0, $kedua['import']['imported']);
        $this->assertSame(2, $kedua['import']['updated']);
        $this->assertSame(1, $kedua['hydrate']['unchanged']);
        $this->assertSame(0, $kedua['hydrate']['created']);

        $this->assertSame(2, ProviderPoint::where('source', 'myhyundai_id')->count());
        $this->assertSame(1, ChargingStation::where('source', 'myhyundai_id')->count());
    }

    public function test_unit_yang_hilang_dari_snapshot_dipruned(): void
    {
        $service = app(ProviderSnapshotSyncService::class, ['source' => 'myhyundai_id']);
        $service->sync(self::SNAPSHOT);

        // Kota Kasablanka hilang dari API → replace-semantics mem-prune di
        // STAGING; di canonical: satu-satunya titik tersisa adalah dealer yang
        // ter-skip (activeIds kosong) → guard anti-hapus-total tidak mem-prune.
        $ketiga = $service->sync($this->snapshotTanpa('659b571068ff798638703a2e'));

        $this->assertSame(1, $ketiga['import']['pruned']);
        $this->assertSame(0, $ketiga['hydrate']['pruned']);

        $this->assertSame(1, ProviderPoint::where('source', 'myhyundai_id')->count());
        // Kasablanka tetap tayang — stasiun canonical tidak dihapus selagi
        // snapshot tinggal titik yang tak bisa dihidrasi.
        $this->assertSame(1, ChargingStation::where('source', 'myhyundai_id')->count());
        $this->assertSame(1, ChargingStation::where('source', 'myhyundai_id')
            ->where('source_station_id', '659b571068ff798638703a2e')
            ->count());
    }

    public function test_operator_kosong_memakai_default_operator_myhyundai(): void
    {
        // Tanpa field operator, operator default per-source harus dipakai —
        // bukan auto-create Provider bernama slug "myhyundai_id".
        $snapshot = self::SNAPSHOT;
        foreach ($snapshot['points'] as &$point) {
            unset($point['operator']);
        }
        unset($point);

        $this->postJson('/api/v1/internal/spklu/myhyundai_id-import', $snapshot, [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        $this->assertSame(1, Provider::query()->count());
        $this->assertSame(1, ChargingStation::where('source', 'myhyundai_id')
            ->where('provider_name', 'My Hyundai EV')
            ->count());
    }

    private function stasiun(string $externalId): ChargingStation
    {
        return ChargingStation::query()
            ->where('source', 'myhyundai_id')
            ->where('source_station_id', $externalId)
            ->firstOrFail();
    }

    /** Snapshot tanpa titik tertentu — metadata.jumlah ikut disesuaikan. */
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
