<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\OperatorDataDisetujui;
use App\Models\PlnSpluOperatorMatch;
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

    public function test_revoke_operator_menyembunyikan_seluruh_baris_providernya(): void
    {
        // REVISI per-provider: revoke = provider TIDAK disetujui → baris
        // fetch + pln_splu-nya disembunyikan SELURUHNYA (curation-first,
        // mode serving_source='pln_splu' → serving kosong sesngit).
        $this->siapkanData();
        OperatorDataDisetujui::query()->delete();

        $sumber = \App\Support\SpkluServing::baseQuery()->pluck('source_station_id')->all();
        $this->assertNotContains('55501', $sumber);
        $this->assertNotContains('55502', $sumber);
        $this->assertNotContains('v-hvt', $sumber);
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
}
