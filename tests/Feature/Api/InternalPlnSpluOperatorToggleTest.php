<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\OperatorDataDisetujui;
use App\Models\PlnSpluOperatorMatch;
use App\Models\PlnSpluPoint;
use App\Services\PlnSpluSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InternalPlnSpluOperatorToggleTest extends TestCase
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

    private function siapkanData(): void
    {
        // Operator HVT approved di toggle.
        OperatorDataDisetujui::create(['operator_name' => 'HVT', 'disetujui_pada' => now()]);
        // Baris fetch HVT.
        ChargingStation::create([
            'source' => 'voltron', 'source_station_id' => 'v-hvt', 'nama_lokasi' => 'HVT Sudirman',
            'latitude' => -6.2, 'longitude' => 106.8, 'country_code' => 'ID',
            'nama_badan_usaha' => 'HVT', 'provider_name' => 'HVT',
        ]);
        // Kembaran pln_splu.
        $pln = ChargingStation::create([
            'source' => 'pln_splu', 'source_station_id' => '55501', 'nama_lokasi' => 'HVT Sudirman Plaza',
            'latitude' => -6.2001, 'longitude' => 106.8, 'country_code' => 'ID',
            'nama_badan_usaha' => 'HVT', 'provider_name' => 'HVT',
        ]);
        PlnSpluOperatorMatch::create([
            'pln_splu_external_id' => '55501', 'charging_station_id' => $pln->id,
            'operator' => 'HVT', 'distance_m' => 11, 'similarity_pct' => 92,
        ]);
        // pln_splu lain TANPA match — satu provider (HVT) approved → tetap dilayani.
        ChargingStation::create([
            'source' => 'pln_splu', 'source_station_id' => '55502', 'nama_lokasi' => 'PLN Depok',
            'latitude' => -6.4, 'longitude' => 106.8, 'country_code' => 'ID',
            'nama_badan_usaha' => 'HVT', 'provider_name' => 'HVT',
        ]);
    }

    public function test_pln_splu_kembaran_operator_terapproval_di_exclude(): void
    {
        $this->siapkanData();

        $sumber = \App\Support\SpkluServing::baseQuery()->pluck('source_station_id')->all();
        $this->assertContains('v-hvt', $sumber);      // fetch tetap dilayani
        $this->assertContains('55502', $sumber);      // pln_splu tanpa match tetap
        $this->assertNotContains('55501', $sumber);   // kembaran HVT di-exclude
    }

    public function test_revoke_operator_hanya_menghapus_kembaran_pln_splu(): void
    {
        // R3 / REVISI R1b (gate hanya pln_splu): revoke = provider TIDAK
        // disetujui → HANYA baris pln_splu-nya yang keluar dari serving
        // (kembaran ter-match + titik pln_splu lain); baris fetch native
        // SELALU dilayani — data fetch adalah pipeline terpercaya.
        $this->siapkanData();
        OperatorDataDisetujui::query()->delete();

        $sumber = \App\Support\SpkluServing::baseQuery()->pluck('source_station_id')->all();
        $this->assertNotContains('55501', $sumber);   // kembaran pln_splu keluar
        $this->assertNotContains('55502', $sumber);   // pln_splu lain ikut keluar (gate tertutup)
        $this->assertContains('v-hvt', $sumber);      // fetch native tetap dilayani
    }

    public function test_endpoint_operator_list_dan_approve(): void
    {
        $this->postJson('/api/v1/internal/spklu/operator-approve', ['operator' => 'HVT'], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        $this->assertTrue(OperatorDataDisetujui::where('operator_name', 'HVT')->exists());

        $this->getJson('/api/v1/internal/spklu/operator-data', [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk()->assertJsonPath('status', 'ok');

        $this->postJson('/api/v1/internal/spklu/operator-revoke', ['operator' => 'HVT'], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();
        $this->assertSame(0, OperatorDataDisetujui::count());
    }

    public function test_token_salah_401(): void
    {
        $this->postJson('/api/v1/internal/spklu/operator-approve', ['operator' => 'HVT'])
            ->assertStatus(401);
    }

    public function test_approve_provider_unknown_ditolak_422(): void
    {
        // Guard: provider UNKNOWN adalah antrean perbaikan manual — tidak boleh
        // approvable (approve-nya akan mass-unhide semua titik tanpa operator).
        foreach (['UNKNOWN', 'unknown'] as $operator) {
            $this->postJson('/api/v1/internal/spklu/operator-approve', ['operator' => $operator], [
                'Authorization' => 'Bearer rahasia-ingest',
            ])->assertStatus(422)->assertJsonValidationErrors('operator');
        }

        $this->assertSame(0, OperatorDataDisetujui::count());
    }

    public function test_operator_approve_memicu_hydrate_provider_id_terisi(): void
    {
        // Follow-up Task B: approve = pintu lahir Provider → langsung re-hydrate
        // canonical agar provider_id terisi SAAT ITU JUGA (/providers menghitung
        // via provider_id — tanpa ini konsisten hanya setelah siklus hydrate
        // berikutnya). Status kurasi titik tidak relevan: hydration memuat semua.
        PlnSpluPoint::create([
            'external_id' => '60001', 'nama' => 'Starvo Tebet',
            'alamat' => 'Jl. Tebet Raya No. 1', 'latitude' => -6.25, 'longitude' => 106.84,
            'operator' => 'Starvo', 'status' => 'Dalam Layanan',
            'status_persetujuan' => 'pending', 'jumlah_poin' => 1,
            'konektor' => [['nama' => 'DC CCS2', 'daya_kw' => 50, 'jumlah' => 2, 'status' => 'available']],
            'raw_payload' => ['external_id' => '60001'], 'diambil_pada' => now(),
        ]);

        // Hydrate canonical SEBELUM approve: provider belum ada → provider_id null.
        app(PlnSpluSyncService::class)->hydrateCanonical();
        $st = ChargingStation::query()
            ->where('source', 'pln_splu')->where('source_station_id', '60001')->first();
        $this->assertNotNull($st);
        $this->assertNull($st->provider_id, 'Pra-approve: provider belum ada → provider_id null.');

        $res = $this->postJson('/api/v1/internal/spklu/operator-approve', ['operator' => 'Starvo'], [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        $this->assertNotNull(
            $st->fresh()->provider_id,
            'Approve memicu hydrate ulang → provider_id langsung terisi.'
        );
        // Response meng-echo statistik hydrate seperti endpoint operator-alias:
        // 1 baris canonical berubah master-nya (provider_id null → terisi).
        $res->assertJsonPath('status', 'ok')->assertJsonPath('hydrate.updated', 1);
    }
}
