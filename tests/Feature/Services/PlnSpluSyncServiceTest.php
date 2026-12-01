<?php

namespace Tests\Feature\Services;

use App\Models\PlnSpluPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlnSpluSyncServiceTest extends TestCase
{
    use RefreshDatabase;

    private function titik(string $id, string $nama = 'Titik Uji', float $lat = -6.2): array
    {
        return [
            'source' => 'pln_splu', 'external_id' => $id, 'nama' => $nama,
            'lat' => $lat, 'lng' => 106.8, 'alamat' => 'Jl. Uji No. 1',
            'operator' => 'PLN', 'status' => 'Dalam Layanan', 'jumlah_poin' => 1,
            'konektor' => [['nama' => 'AC TYPE 2', 'daya_kw' => null, 'jumlah' => 1, 'status' => 'charging']],
            'pln_splu' => ['daya_kw' => 22, 'buka_247' => true],
        ];
    }

    public function test_import_pertama_semua_pending(): void
    {
        $svc = app(\App\Services\PlnSpluSyncService::class);
        $stats = $svc->importStaging(['metadata' => [], 'points' => [
            $this->titik('10561'), $this->titik('10562', 'Titik Dua', -6.3),
        ]]);

        $this->assertSame(2, $stats['imported']);
        $this->assertSame(2, PlnSpluPoint::where('status_persetujuan', 'pending')->count());
        $this->assertSame(0, PlnSpluPoint::where('status_persetujuan', 'approved')->count());
    }

    public function test_reimport_tidak_mengubah_status_approved_dan_metadata_kurasi(): void
    {
        $svc = app(\App\Services\PlnSpluSyncService::class);
        $svc->importStaging(['metadata' => [], 'points' => [$this->titik('10561')]]);

        $p = PlnSpluPoint::where('external_id', '10561')->first();
        $p->update([
            'status_persetujuan' => 'approved',
            'disetujui_pada' => '2026-12-01 08:00:00',
            'disetujui_oleh' => 'dityo', 'catatan' => 'cek lapangan ok',
        ]);

        // Snapshot baru: konten nama berubah.
        $svc->importStaging(['metadata' => [], 'points' => [$this->titik('10561', 'Titik Nama Baru')]]);

        $p->refresh();
        $this->assertSame('Titik Nama Baru', $p->nama);            // konten ikut update
        $this->assertSame('approved', $p->status_persetujuan);      // status dipertahankan
        $this->assertSame('dityo', $p->disetujui_oleh);             // metadata kurasi utuh
        $this->assertSame('2026-12-01 08:00:00', $p->disetujui_pada->format('Y-m-d H:i:s'));
    }

    public function test_tanpa_prune_baris_hilang_dari_snapshot_tetap_ada(): void
    {
        $svc = app(\App\Services\PlnSpluSyncService::class);
        $svc->importStaging(['metadata' => [], 'points' => [$this->titik('10561')]]);
        $svc->importStaging(['metadata' => [], 'points' => [$this->titik('10562', 'Titik Dua', -6.3)]]);

        $this->assertSame(2, PlnSpluPoint::count()); // 10561 tidak dihapus
    }

    public function test_sanity_gate_422(): void
    {
        $svc = app(\App\Services\PlnSpluSyncService::class);
        $svc->importStaging(['metadata' => [], 'points' => array_map(
            fn ($i) => $this->titik((string) $i, "T$i", -6.2 - $i * 0.01), range(1, 10)
        )]);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $svc->importStaging(['metadata' => [], 'points' => [$this->titik('10561')]]); // 1 < 0.8×10
    }

    public function test_external_id_tidak_valid_422(): void
    {
        $svc = app(\App\Services\PlnSpluSyncService::class);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $svc->importStaging(['metadata' => [], 'points' => [['nama' => 'tanpa id', 'lat' => -6.2, 'lng' => 106.8]]]);
    }
}
