<?php

namespace Tests\Feature\Services;

use App\Models\ChargingStation;
use App\Models\PlnSpluPoint;
use App\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlnSpluHydrateCanonicalTest extends TestCase
{
    use RefreshDatabase;

    private function buatTitik(string $id, string $status, string $operator = 'PLN'): PlnSpluPoint
    {
        return PlnSpluPoint::create([
            'external_id' => $id, 'nama' => "Titik $id",
            'alamat' => 'Jl. Hydrate No. 1', 'latitude' => -6.2 + strlen($id) * 0.001,
            'longitude' => 106.8, 'operator' => $operator, 'status' => 'Dalam Layanan',
            'status_persetujuan' => $status, 'jumlah_poin' => 1,
            'konektor' => [['nama' => 'DC CCS2', 'daya_kw' => 50, 'jumlah' => 2, 'status' => 'available']],
            'raw_payload' => ['external_id' => $id], 'diambil_pada' => now(),
        ]);
    }

    public function test_hanya_approved_yang_masuk_canonical(): void
    {
        $this->buatTitik('90001', 'approved');
        $this->buatTitik('90002', 'pending');
        $this->buatTitik('90003', 'rejected');

        $stats = app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $this->assertSame(1, $stats['created']);
        $this->assertSame(1, ChargingStation::where('source', 'pln_splu')->count());
        $st = ChargingStation::where('source', 'pln_splu')->first();
        $this->assertSame('90001', (string) $st->source_station_id);
        $this->assertNotNull($st->provider_id);          // provider auto-create dari operator
        $this->assertSame('PLN', $st->provider_name);
        $this->assertSame(2, $st->total_konektor);        // dari baris konektor
    }

    public function test_operator_manual_menang_atas_raw(): void
    {
        $p = $this->buatTitik('90004', 'approved', 'UNKNOWN');
        $p->update(['operator_manual' => 'Starvo']);

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $st = ChargingStation::where('source', 'pln_splu')->where('source_station_id', '90004')->first();
        $this->assertSame('Starvo', $st->provider_name);
        $this->assertSame('Starvo', $st->nama_badan_usaha);
    }

    public function test_reject_setelah_approve_menghapus_canonical(): void
    {
        $p = $this->buatTitik('90005', 'approved');
        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();
        $this->assertSame(1, ChargingStation::where('source', 'pln_splu')->count());

        $p->update(['status_persetujuan' => 'rejected']);
        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $this->assertSame(0, ChargingStation::where('source', 'pln_splu')->count()); // pruned
    }

    public function test_provider_tidak_duplikat_antar_titik(): void
    {
        $this->buatTitik('90006', 'approved', 'HVT');
        $this->buatTitik('90007', 'approved', 'HVT');

        app(\App\Services\CanonicalStationHydrateService::class)->hydrateFromPlnSplu();

        $this->assertSame(1, Provider::where('name', 'HVT')->count());
    }
}
