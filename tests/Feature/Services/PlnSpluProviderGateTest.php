<?php

namespace Tests\Feature\Services;

use App\Models\ChargingStation;
use App\Models\OperatorDataDisetujui;
use App\Models\PlnSpluPoint;
use App\Models\Provider;
use App\Models\ProviderAlias;
use App\Services\CanonicalStationHydrateService;
use App\Support\SpkluServing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Provider approval-gated (spec kurasi 2026-12-01, Task B): hydration
 * pln_splu TIDAK lagi auto-create Provider — provider baru hanya lahir
 * lewat operator-approve (satu pintu; /providers menghitung via provider_id,
 * jadi tanpa approval provider tidak tampak di sana). Alias penyamaan ejaan
 * memetakan operator efektif → nama resmi sebelum resolusi provider, dan
 * operator-alias memicu re-hydrate agar baris canonical terlanjur bernama
 * lama ikut pindah ke nama resmi.
 */
class PlnSpluProviderGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'spklu.ingest_token' => 'rahasia-ingest',
            'spklu.serving_source' => 'pln_splu',
        ]);
    }

    private function buatTitik(string $id, string $operator): PlnSpluPoint
    {
        return PlnSpluPoint::create([
            'external_id' => $id, 'nama' => "Titik $id",
            'alamat' => 'Jl. Gate No. 1', 'latitude' => -6.2 + strlen($id) * 0.001,
            'longitude' => 106.8, 'operator' => $operator, 'status' => 'Dalam Layanan',
            'status_persetujuan' => 'pending', 'jumlah_poin' => 1,
            'konektor' => [['nama' => 'DC CCS2', 'daya_kw' => 50, 'jumlah' => 2, 'status' => 'available']],
            'raw_payload' => ['external_id' => $id], 'diambil_pada' => now(),
        ]);
    }

    private function hydrate(): array
    {
        return app(CanonicalStationHydrateService::class)->hydrateFromPlnSplu();
    }

    private function postKurasi(string $path, array $payload)
    {
        return $this->postJson("/api/v1/internal/spklu/$path", $payload, [
            'Authorization' => 'Bearer rahasia-ingest',
        ]);
    }

    public function test_hydration_operator_baru_tidak_membuat_provider_row(): void
    {
        $this->buatTitik('70001', 'Starvo');

        $this->hydrate();

        $this->assertSame(0, Provider::count());
        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '70001')->first();
        $this->assertNull($st->provider_id);
        $this->assertSame('Starvo', $st->provider_name);
    }

    public function test_operator_approve_membuat_provider_row(): void
    {
        $this->postKurasi('operator-approve', ['operator' => 'Starvo'])->assertOk();

        $provider = Provider::query()->where('name', 'Starvo')->first();
        $this->assertNotNull($provider, 'Approval = satu pintu lahirnya Provider baru.');
        $this->assertSame(1, (int) $provider->status);
        $this->assertTrue(OperatorDataDisetujui::where('operator_name', 'Starvo')->exists());

        // Approve ulang idempoten — firstOrCreate tidak menduplikasi.
        $this->postKurasi('operator-approve', ['operator' => 'Starvo'])->assertOk();
        $this->assertSame(1, Provider::where('name', 'Starvo')->count());
    }

    public function test_alias_menyatukan_dua_ejaan_dan_rehydrate(): void
    {
        $this->buatTitik('70002', 'Istarva Power');
        $this->buatTitik('70003', 'Istarva Power');
        $this->hydrate();
        $this->assertSame(
            2,
            ChargingStation::where('source', 'pln_splu')->where('provider_name', 'Istarva Power')->count()
        );

        // Alias case-insensitive: ejaan berbeda huruf tetap tertangkap.
        $this->postKurasi('operator-alias', ['alias' => 'istarva power', 'operator' => 'Starvo'])
            ->assertOk()->assertJsonPath('status', 'ok');

        $row = ProviderAlias::query()->where('provider_name', 'Starvo')->first();
        $this->assertNotNull($row, 'Endpoint men-upsert baris alias.');
        $this->assertSame('istarva power', $row->alias);

        // Endpoint memicu hydrateCanonical — baris canonical pindah nama.
        $this->assertSame(
            2,
            ChargingStation::where('source', 'pln_splu')->where('provider_name', 'Starvo')->count()
        );

        // Re-hydrate lagi (jalur import rutin) — tetap konsisten nama resmi.
        $this->hydrate();
        $this->assertSame(0, ChargingStation::where('source', 'pln_splu')->where('provider_name', 'Istarva Power')->count());
        $this->assertSame(
            2,
            ChargingStation::where('source', 'pln_splu')->where('provider_name', 'Starvo')->count()
        );
    }

    public function test_operator_data_grouping_mengikuti_alias_sebelum_rehydrate(): void
    {
        $this->buatTitik('70004', 'Istarva Power');
        $this->hydrate(); // canonical masih 'Istarva Power' — panel harus sudah menyatukan.

        // Buat alias LANGSUNG via model (bukan endpoint) agar canonical sengaja belum re-hydrate.
        ProviderAlias::create(['alias' => 'Istarva Power', 'provider_name' => 'Starvo']);

        $this->getJson('/api/v1/internal/spklu/operator-data', [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        $perOperator = collect($this->getJson('/api/v1/internal/spklu/operator-data', [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->json('data'))->pluck('titik_pln_splu', 'operator');

        $this->assertSame(1, $perOperator['Starvo'] ?? 0, 'Varian ejaan harus ter-grouping ke nama resmi.');
        $this->assertArrayNotHasKey('Istarva Power', $perOperator);
    }

    public function test_approve_lewat_alias_membuat_provider_kanonik(): void
    {
        ProviderAlias::create(['alias' => 'Istarva Power', 'provider_name' => 'Starvo']);

        $this->postKurasi('operator-approve', ['operator' => 'Istarva Power'])->assertOk();

        $this->assertSame(1, Provider::where('name', 'Starvo')->count(), 'Approve alias = lahirnya provider KANONIK.');
        $this->assertSame(0, Provider::where('name', 'Istarva Power')->count());
        $this->assertTrue(OperatorDataDisetujui::where('operator_name', 'Starvo')->exists());
    }

    public function test_serving_gate_mengenali_nama_resmi(): void
    {
        $this->buatTitik('70005', 'Starvo');
        $this->hydrate();

        $baris = fn () => SpkluServing::baseQuery()->pluck('source_station_id')->all();

        $this->assertNotContains('70005', $baris(), 'Belum approve → pln_splu disembunyikan (provider_id null pun).');

        $this->postKurasi('operator-approve', ['operator' => 'Starvo'])->assertOk();

        $this->assertContains('70005', $baris(), 'Gate match provider_name — provider_id null tidak menghalangi serving.');
    }

    public function test_operator_alias_wajib_field_dan_tolak_unknown(): void
    {
        $sebelum = ProviderAlias::count();

        $this->postKurasi('operator-alias', ['alias' => 'x'])->assertStatus(422);
        $this->postKurasi('operator-alias', ['operator' => 'x'])->assertStatus(422);

        // Menutup celah guard UNKNOWN (presedensi 800ba2c): alias 'unknown'
        // → mass-rename semua titik tanpa operator ke satu provider.
        $this->postKurasi('operator-alias', ['alias' => 'unknown', 'operator' => 'Starvo'])->assertStatus(422);
        $this->postKurasi('operator-alias', ['alias' => 'x', 'operator' => 'UNKNOWN'])->assertStatus(422);

        // Tidak ada alias baru dari request invalid (seed migrasi HVT tetap ada).
        $this->assertSame($sebelum, ProviderAlias::count());
        $this->assertSame(0, ProviderAlias::whereIn('alias', ['x', 'unknown'])->count());
    }
}
