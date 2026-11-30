<?php

namespace Tests\Feature\Commands;

use App\Models\BuzzIdPoint;
use App\Services\BuzzIdSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncBuzzIdCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_buzz_id_points_siap(): void
    {
        $point = BuzzIdPoint::create([
            'external_id' => 4, 'nama' => 'Kencana Tower',
            'latitude' => -6.2, 'longitude' => 106.8, 'operator' => 'Buzz ID',
            'konektor' => [['nama' => 'DC', 'daya_kw' => 20.0, 'jumlah' => 2]],
            'raw_payload' => ['external_id' => 4],
        ]);

        $this->assertSame(1, BuzzIdPoint::count());
        $this->assertSame('Kencana Tower', $point->nama);
        $this->assertSame('DC', $point->konektor[0]['nama']);
    }

    public function test_import_baru_idempoten_dan_prune(): void
    {
        $service = app(BuzzIdSyncService::class);
        $titik = fn (array $ids) => ['metadata' => ['diambil_pada' => '2026-11-30T01:00:00Z'],
            'points' => array_map(fn ($id) => [
                'external_id' => $id, 'nama' => "Buzz Titik $id", 'lat' => -6.2 + $id * 0.01, 'lng' => 106.8,
                'operator' => 'Buzz ID', 'status' => null, 'jumlah_poin' => 1,
                'konektor' => [['nama' => 'DC', 'daya_kw' => 20.0, 'jumlah' => 1, 'status' => null]],
                'buzz' => ['evses' => [['id' => (string) $id, 'status' => 'available']], 'tarif' => []],
            ], $ids)];

        $satu = $service->import($titik([1]));
        $this->assertSame(1, $satu['imported']);

        // Idempoten: snapshot sama → updated, tidak menduplikasi.
        $dua = $service->import($titik([1, 2]));
        $this->assertSame(1, $dua['imported']);
        $this->assertSame(1, $dua['updated']);
        $this->assertSame(2, BuzzIdPoint::count());

        // Replace-semantics: titik hilang dari snapshot di-prune.
        $tiga = $service->import($titik([2]));
        $this->assertSame(1, $tiga['pruned']);
        $this->assertSame([2], BuzzIdPoint::pluck('external_id')->all());
    }

    public function test_sanity_gate_menolak_dan_db_utuh(): void
    {
        $service = app(BuzzIdSyncService::class);
        $titik = fn (int $n) => ['metadata' => [], 'points' => array_map(fn ($i) => [
            'external_id' => $i, 'nama' => "T $i", 'lat' => -6.2, 'lng' => 106.8,
            'operator' => 'Buzz ID', 'jumlah_poin' => 1,
            'konektor' => [['nama' => 'DC', 'daya_kw' => 20.0, 'jumlah' => 1]],
        ], range(1, $n))];
        $service->import($titik(10));

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->import($titik(1)); // 1 < 80% × 10
    }
}
