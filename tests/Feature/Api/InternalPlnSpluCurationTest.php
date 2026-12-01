<?php

namespace Tests\Feature\Api;

use App\Models\ChargingStation;
use App\Models\PlnSpluPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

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

    public function test_approve_bulk_mengubah_status_dan_memicu_hydrate(): void
    {
        $a = $this->buat('70001');
        $b = $this->buat('70002');

        $this->kirim('/api/v1/internal/spklu/pln-splu-approve', [
            'ids' => ['70001', '70002'], 'catatan' => 'batch pertama',
        ])->assertOk()->assertJsonPath('status', 'ok');

        $this->assertSame(2, PlnSpluPoint::where('status_persetujuan', 'approved')->count());
        $this->assertSame('batch pertama', $a->refresh()->catatan);
        $this->assertSame(2, ChargingStation::where('source', 'pln_splu')->count()); // hydrate terpicu
    }

    public function test_reject_wajib_catatan(): void
    {
        $this->buat('70003');
        $this->kirim('/api/v1/internal/spklu/pln-splu-reject', ['ids' => ['70003']])
            ->assertStatus(422);
        $this->kirim('/api/v1/internal/spklu/pln-splu-reject', ['ids' => ['70003'], 'catatan' => 'koordinat di laut'])
            ->assertOk();
        $this->assertSame('rejected', PlnSpluPoint::where('external_id', '70003')->first()->status_persetujuan);
        $this->assertSame(0, ChargingStation::where('source', 'pln_splu')->count());
    }

    public function test_set_operator_mengisi_operator_manual_tanpa_mengubah_status(): void
    {
        $p = $this->buat('70004', 'pending', null); // UNKNOWN
        $this->kirim('/api/v1/internal/spklu/pln-splu-set-operator', ['ids' => ['70004'], 'operator' => 'HVT'])
            ->assertOk();
        $p->refresh();
        $this->assertSame('HVT', $p->operator_manual);
        $this->assertSame('pending', $p->status_persetujuan); // alur approval tetap jalan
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

    public function test_semua_endpoint_token_wajib(): void
    {
        foreach ([
            ['GET', '/api/v1/internal/spklu/pln-splu-pending'],
            ['POST', '/api/v1/internal/spklu/pln-splu-approve'],
            ['POST', '/api/v1/internal/spklu/pln-splu-reject'],
            ['POST', '/api/v1/internal/spklu/pln-splu-set-operator'],
        ] as [$meth, $uri]) {
            $this->{$meth.'Json'}($uri, ['ids' => []])->assertStatus(401);
        }
    }
}
