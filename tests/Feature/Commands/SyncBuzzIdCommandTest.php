<?php

namespace Tests\Feature\Commands;

use App\Models\BuzzIdPoint;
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
}
