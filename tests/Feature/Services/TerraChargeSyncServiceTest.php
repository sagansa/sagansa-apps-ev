<?php

namespace Tests\Feature\Services;

use App\Models\TerraChargePoint;
use App\Services\TerraChargeSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TerraChargeSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    /** Bentuk identik dengan data/spklu_points_terra_charge.json hasil fetcher. */
    private function snapshot(array $titik, string $diambil = '2026-11-28T23:30:00Z'): array
    {
        return ['metadata' => ['diambil_pada' => $diambil, 'jumlah' => count($titik)], 'points' => $titik];
    }

    private function titik(string $id = 'terra-charge-21', string $nama = 'PT. Asuransi Central Asia - Pondok Indah'): array
    {
        return [
            'source' => 'terra_charge', 'external_id' => $id, 'nama' => $nama,
            'lat' => -6.2900404, 'lng' => 106.7811424,
            'alamat' => 'ACA KIA SUZUKI Pondok Indah Jl. TB Simatupang Kav. 3B',
            'kota' => 'South Jakarta', 'provinsi' => 'Jakarta', 'kode_pos' => '12310',
            'operator' => 'Terra Charge', 'status' => null, 'jumlah_poin' => 1,
            'konektor' => [['nama' => 'TYPE2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'Available']],
            'terra_charge' => [
                'chargers' => [], 'harga' => [],
                'harga_stasiun' => ['price_per_unit_ac' => 2475.0, 'price_per_unit_dc' => 2475.0,
                                    'price_per_unit_electricity' => 1460.0, 'currency' => 'Rp'],
            ],
        ];
    }

    public function test_import_snapshot_baru(): void
    {
        $stats = app(TerraChargeSyncService::class)
            ->import($this->snapshot([$this->titik(), $this->titik('terra-charge-25')]));

        $this->assertSame(2, $stats['imported']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(0, $stats['pruned']);
        $this->assertSame(2, TerraChargePoint::count());
    }

    public function test_external_id_string_tersimpan_verbatim(): void
    {
        app(TerraChargeSyncService::class)->import($this->snapshot([$this->titik()]));

        $this->assertSame(
            'terra-charge-21',
            TerraChargePoint::query()->value('external_id')
        );
    }

    public function test_external_id_numerik_ditolak(): void
    {
        $buruk = $this->titik();
        $buruk['external_id'] = 21;

        $this->expectException(ValidationException::class);
        app(TerraChargeSyncService::class)->import($this->snapshot([$buruk]));
    }

    public function test_reimport_tidak_duplikasi_dan_mengubah_data(): void
    {
        $service = app(TerraChargeSyncService::class);
        $service->import($this->snapshot([$this->titik('terra-charge-21', 'Nama Lama')]));

        $stats = $service->import($this->snapshot([
            $this->titik('terra-charge-21', 'Nama Baru'),
            $this->titik('terra-charge-25'),
        ]));

        $this->assertSame(1, $stats['imported']);
        $this->assertSame(1, $stats['updated']);
        $this->assertSame(
            'Nama Baru',
            TerraChargePoint::where('external_id', 'terra-charge-21')->value('nama')
        );
        $this->assertSame(2, TerraChargePoint::count());
    }

    public function test_replace_semantics_hapus_titik_yang_hilang(): void
    {
        $service = app(TerraChargeSyncService::class);
        $service->import($this->snapshot([$this->titik(), $this->titik('terra-charge-25')]));

        $stats = $service->import($this->snapshot([$this->titik()]));

        $this->assertSame(1, $stats['pruned']);
        $this->assertSame(1, TerraChargePoint::count());
    }

    public function test_sanity_gate_menolak_penurunan_drastis(): void
    {
        $service = app(TerraChargeSyncService::class);
        $service->import($this->snapshot([$this->titik(), $this->titik('terra-charge-25'),
                                          $this->titik('terra-charge-26')]));

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('sanity gate');

        $service->import($this->snapshot([$this->titik()]));
    }

    public function test_gate_baseline_nol_lolos(): void
    {
        $stats = app(TerraChargeSyncService::class)->import($this->snapshot([$this->titik()]));

        $this->assertSame(1, $stats['imported']);
        $this->assertSame(0, $stats['baseline']);
    }

    public function test_snapshot_tanpa_points_ditolak(): void
    {
        $this->expectException(ValidationException::class);
        app(TerraChargeSyncService::class)->import(['metadata' => []]);
    }
}
