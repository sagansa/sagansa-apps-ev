<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\PlnSpluPoint;
use App\Models\ProviderAlias;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kurasi pln_splu PER PROVIDER (REVISI 2026-12-01): endpoint approve/reject
 * per titik DIHAPUS — tersisa pending list, set-operator, dan toggle
 * operator (operator-data/operator-approve/operator-revoke). Panel pemilihan
 * provider memakai kolom titik_pln_splu dari operator-data.
 */
class InternalPlnSpluCurationTest extends TestCase
{
    use RefreshDatabase;

    private function buat(string $id, string $status = 'pending', ?string $operator = 'PLN'): PlnSpluPoint
    {
        return PlnSpluPoint::create([
            'external_id' => $id, 'nama' => "Titik $id", 'alamat' => 'Jl. Kurasi 1',
            'latitude' => -6.2, 'longitude' => 106.8, 'operator' => $operator,
            'status' => null, 'status_persetujuan' => $status,
            'konektor' => [], 'raw_payload' => [], 'diambil_pada' => now(),
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['spklu.ingest_token' => 'rahasia-ingest']);
    }

    private function kirim(string $uri, array $body): \Illuminate\Testing\TestResponse
    {
        return $this->postJson($uri, $body, ['Authorization' => 'Bearer rahasia-ingest']);
    }

    public function test_endpoint_approve_reject_per_titik_sudah_dihapus(): void
    {
        // R2: panel per titik dihapus — route-nya tidak lagi terdaftar.
        $this->kirim('/api/v1/internal/spklu/pln-splu-approve', ['ids' => ['70001']])
            ->assertStatus(404);
        $this->kirim('/api/v1/internal/spklu/pln-splu-reject', ['ids' => ['70001'], 'catatan' => 'x'])
            ->assertStatus(404);
    }

    public function test_set_operator_mengisi_operator_manual_tanpa_mengubah_status(): void
    {
        $p = $this->buat('70004', 'pending', null); // UNKNOWN
        $this->kirim('/api/v1/internal/spklu/pln-splu-set-operator', ['ids' => ['70004'], 'operator' => 'HVT'])
            ->assertOk();
        $p->refresh();
        $this->assertSame('HVT', $p->operator_manual);
        $this->assertSame('pending', $p->status_persetujuan); // jejak staging tetap
    }

    public function test_set_operator_wajib_ids_dan_operator(): void
    {
        $this->buat('70008');
        $this->kirim('/api/v1/internal/spklu/pln-splu-set-operator', ['ids' => []])
            ->assertStatus(422);
        $this->kirim('/api/v1/internal/spklu/pln-splu-set-operator', ['ids' => ['70008']])
            ->assertStatus(422);
    }

    public function test_pending_list_filter_dan_ringkas(): void
    {
        $this->buat('70005');
        $this->buat('70006', 'approved');
        $this->buat('70007', 'pending', null);
        $r = $this->getJson('/api/v1/internal/spklu/pln-splu-pending?status=pending', [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();
        $r->assertJsonPath('ringkas.pending', 2);
        $r->assertJsonPath('ringkas.approved', 1);
        $r->assertJsonPath('ringkas.unknown', 1);
        $this->assertCount(2, $r->json('data'));
    }

    public function test_operator_list_menyertakan_titik_pln_splu_per_provider(): void
    {
        // R4: kolom titik_pln_splu dari canonical provider_name — angka panel
        // = efek serving aktual saat provider di-approve.
        ChargingStation::create([
            'source' => 'pln_splu', 'source_station_id' => '55601', 'nama_lokasi' => 'HVT A',
            'latitude' => -6.2, 'longitude' => 106.8, 'country_code' => 'ID',
            'nama_badan_usaha' => 'HVT', 'provider_name' => 'HVT',
        ]);
        ChargingStation::create([
            'source' => 'pln_splu', 'source_station_id' => '55602', 'nama_lokasi' => 'HVT B',
            'latitude' => -6.21, 'longitude' => 106.8, 'country_code' => 'ID',
            'nama_badan_usaha' => 'HVT', 'provider_name' => 'HVT',
        ]);
        ChargingStation::create([
            'source' => 'voltron', 'source_station_id' => 'v-1', 'nama_lokasi' => 'Voltron C',
            'latitude' => -6.22, 'longitude' => 106.8, 'country_code' => 'ID',
            'nama_badan_usaha' => 'Voltron', 'provider_name' => 'Voltron',
        ]);

        $data = collect($this->getJson('/api/v1/internal/spklu/operator-data', [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk()->json('data'))->pluck(null, 'operator');

        $this->assertSame(2, $data['HVT']['titik_pln_splu']);
        $this->assertSame(0, $data['HVT']['titik_native']);
        $this->assertSame(0, $data['Voltron']['titik_pln_splu']);
        $this->assertSame(1, $data['Voltron']['titik_native']);
        $this->assertFalse($data['HVT']['disetujui']);
    }

    public function test_operator_list_menyertakan_alias_per_provider(): void
    {
        // Alias visibility: baris Starvo membawa daftar alias yang menunjuk
        // ke provider itu (jejak penggabungan), tanpa mengubah hitungan.
        ProviderAlias::create(['alias' => 'Istarva Power', 'provider_name' => 'Starvo']);
        ChargingStation::create([
            'source' => 'pln_splu', 'source_station_id' => '55701', 'nama_lokasi' => 'Starvo A',
            'latitude' => -6.2, 'longitude' => 106.8, 'country_code' => 'ID',
            'nama_badan_usaha' => 'Starvo', 'provider_name' => 'Starvo',
        ]);
        // Alias-only: provider 'PLN Mobile' baru di-approve tapi canonical-nya
        // masih menyebut alias — tetap muncul di daftar dengan semua titik 0.
        ProviderAlias::create(['alias' => 'Starvo Lite', 'provider_name' => 'PLN Mobile']);

        $data = collect($this->getJson('/api/v1/internal/spklu/operator-data', [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk()->json('data'))->pluck(null, 'operator');

        $this->assertSame(['Istarva Power'], $data['Starvo']['alias']);
        $this->assertSame(1, $data['Starvo']['titik_pln_splu']);
        $this->assertSame(0, $data['Starvo']['titik_native']);

        $this->assertArrayHasKey('PLN Mobile', $data);
        $this->assertSame(['Starvo Lite'], $data['PLN Mobile']['alias']);
        $this->assertSame(0, $data['PLN Mobile']['titik_pln_splu']);
        $this->assertSame(0, $data['PLN Mobile']['titik_native']);
        $this->assertSame(0, $data['PLN Mobile']['match_pln_splu']);
    }

    public function test_semua_endpoint_token_wajib(): void
    {
        foreach ([
            ['GET', '/api/v1/internal/spklu/pln-splu-pending'],
            ['POST', '/api/v1/internal/spklu/pln-splu-set-operator'],
            ['GET', '/api/v1/internal/spklu/operator-data'],
            ['POST', '/api/v1/internal/spklu/operator-approve'],
            ['POST', '/api/v1/internal/spklu/operator-revoke'],
        ] as [$meth, $uri]) {
            $this->{$meth.'Json'}($uri, ['ids' => []])->assertStatus(401);
        }
    }

    public function test_filter_unknown_dan_per_page(): void
    {
        // UNKNOWN = operator raw kosong + tanpa perbaikan manual.
        $this->buat('71001', 'pending', null);
        $this->buat('71002', 'pending', 'PLN');
        $this->buat('71003', 'pending', null);
        $this->buat('71004', 'approved', null);

        $r = $this->getJson('/api/v1/internal/spklu/pln-splu-pending?status=pending&unknown=1&per_page=100', [
            'Authorization' => 'Bearer rahasia-ingest',
        ])->assertOk();

        $ids = collect($r->json('data'))->pluck('external_id')->all();
        $this->assertSame(['71001', '71003'], $ids);
        $this->assertSame(100, $r->json('per_page'));
    }
}
