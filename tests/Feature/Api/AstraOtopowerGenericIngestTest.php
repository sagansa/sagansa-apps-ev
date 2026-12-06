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
 * Astra Otopower — konsumen keempat jalur generik provider snapshot (pola
 * charge_plus 2026-12-06). Beda sadar: operator snapshot "Astra Otopower"
 * TIDAK exact-match nama resmi era CSV "ASTRA OTOPOWER" — pemetaan lewat
 * seed alias (pola HVT/charge_plus), tanpa auto-create; external_id UUID
 * string situs web; konektor TANPA daya (type_charge/watt tetap null) dan
 * status web "Tersedia/Digunakan" sudah dipetakan fetcher ke
 * available/charging sebelum snapshot dibentuk.
 */
class AstraOtopowerGenericIngestTest extends TestCase
{
    use RefreshDatabase;

    private const SNAPSHOT = [
        'metadata' => ['diambil_pada' => '2026-11-27T17:31:48Z', 'jumlah' => 2],
        'points' => [
            [
                'source' => 'astra_otopower',
                'external_id' => '3LJvHkvQWHuPKsSPoGgIxTcgtGwZ7I',
                'nama' => '59 Hub', 'lat' => 3.5711646, 'lng' => 98.6647078,
                'alamat' => 'Jl. Mongonsidi No.59, Polonia, Kota Medan',
                'kota' => null, 'provinsi' => null,
                'operator' => 'Astra Otopower', 'status' => null, 'jumlah_poin' => 3,
                'konektor' => [
                    ['nama' => 'CCS (Kanan)', 'daya_kw' => null, 'jumlah' => 1, 'status' => 'available'],
                    ['nama' => 'CCS (Kiri)', 'daya_kw' => null, 'jumlah' => 1, 'status' => 'charging'],
                    ['nama' => 'AC Type 2 (kanan)', 'daya_kw' => null, 'jumlah' => 1, 'status' => 'available'],
                ],
            ],
            [
                'source' => 'astra_otopower',
                'external_id' => 'SecondUuidDariSitusWeb012345678',
                'nama' => 'Astra Otoservice Bintaro', 'lat' => -6.26, 'lng' => 106.73,
                'operator' => 'Astra Otopower', 'status' => null, 'jumlah_poin' => 1,
                'konektor' => [
                    ['nama' => 'CCS', 'daya_kw' => null, 'jumlah' => 1, 'status' => 'Unavailable'],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
        // Paritas production: provider "ASTRA OTOPOWER" sudah ada (era CSV
        // master, id 577 — ejaan kapital verbatim kolom provider CSV).
        Provider::query()->create(['name' => 'ASTRA OTOPOWER', 'status' => 1]);
    }

    public function test_ingest_astra_otopower_diterima_jalur_generik(): void
    {
        // URL source = id registry verbatim (underscore) — constraint route
        // generik sengaja tanpa '-' agar route eksplisit lama tetap menang.
        $response = $this->postJson('/api/v1/internal/spklu/astra_otopower-import', self::SNAPSHOT, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('import.imported', 2);
        $response->assertJsonPath('hydrate.created', 2);

        $this->assertSame(2, ProviderPoint::where('source', 'astra_otopower')->count());
        $this->assertSame(2, ChargingStation::where('source', 'astra_otopower')->count());
        // UUID situs web tersimpan verbatim (bukan di-cast int).
        $this->assertSame('3LJvHkvQWHuPKsSPoGgIxTcgtGwZ7I',
            ProviderPoint::query()->orderBy('id')->first()->external_id);
    }

    public function test_hydrate_provider_resmi_dari_alias_tanpa_auto_create(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'astra_otopower'])
            ->sync(self::SNAPSHOT);

        // Alias memetakan operator snapshot "Astra Otopower" → resmi era
        // CSV "ASTRA OTOPOWER"; provider existing terpakai, auto-create
        // TIDAK terpicu (tidak ada provider kembar ejaan beda).
        $this->assertSame(1, Provider::query()->where('name', 'ASTRA OTOPOWER')->count());
        $this->assertSame(0, Provider::query()->where('name', 'Astra Otopower')->count());

        $station = ChargingStation::query()
            ->where('source', 'astra_otopower')
            ->where('source_station_id', '3LJvHkvQWHuPKsSPoGgIxTcgtGwZ7I')
            ->first();
        $this->assertNotNull($station);
        $this->assertSame('ASTRA OTOPOWER', $station->provider_name);
        $this->assertSame('ASTRA OTOPOWER', $station->nama_badan_usaha);
        $this->assertNotNull($station->provider_id);

        // Availability dari status terpetakan fetcher: 2 available + 1
        // charging dari 3 konektor.
        $this->assertSame('available', $station->availability_level);
        $this->assertSame(2, (int) $station->available_count);
        $this->assertSame(1, (int) $station->charging_count);

        // Sumber web tanpa daya per konektor — type_charge/watt tetap null,
        // titik tetap sah dan tersaji.
        $this->assertNull($station->type_charge);

        // Titik ber-status tak terpetakan (Unavailable) saja → offline,
        // tetap ter-hydrate (bukan di-skip).
        $offline = ChargingStation::query()
            ->where('source', 'astra_otopower')
            ->where('source_station_id', 'SecondUuidDariSitusWeb012345678')
            ->first();
        $this->assertNotNull($offline);
        $this->assertSame('offline', $offline->availability_level);
    }

    public function test_serving_menyertakan_sumber_astra_otopower(): void
    {
        app(ProviderSnapshotSyncService::class, ['source' => 'astra_otopower'])
            ->sync(self::SNAPSHOT);

        $this->assertContains('astra_otopower', CanonicalStationHydrateService::SOURCES_FETCH);

        $sumber = SpkluServing::baseQuery()->get()->pluck('source')->unique()->values()->all();
        $this->assertContains('astra_otopower', $sumber);
    }

    public function test_reimport_idempoten(): void
    {
        $layanan = app(ProviderSnapshotSyncService::class, ['source' => 'astra_otopower']);
        $layanan->sync(self::SNAPSHOT);
        $layanan->sync(self::SNAPSHOT);

        $this->assertSame(2, ProviderPoint::where('source', 'astra_otopower')->count());
        $this->assertSame(2, ChargingStation::where('source', 'astra_otopower')->count());
    }
}
