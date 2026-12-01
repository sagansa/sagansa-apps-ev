<?php

namespace Tests\Feature\Commands;

use App\Models\BuzzIdPoint;
use App\Models\ChargingStation;
use App\Services\BuzzIdSyncService;
use App\Support\SpkluServing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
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

    public function test_hydrate_kanonik_provider_tarif_availability(): void
    {
        $service = app(BuzzIdSyncService::class);
        $service->import(['metadata' => ['diambil_pada' => '2026-11-30T01:00:00Z'], 'points' => [[
            'external_id' => 9, 'nama' => 'Atria @Sudirman', 'lat' => -6.225, 'lng' => 106.81,
            'alamat' => 'Jl. Sudirman', 'kota' => 'Jakarta Selatan', 'provinsi' => 'DKI Jakarta',
            'operator' => 'Buzz ID', 'status' => null, 'jumlah_poin' => 2,
            'konektor' => [['nama' => 'DC', 'daya_kw' => 20.0, 'jumlah' => 2, 'status' => null]],
            'buzz' => [
                'evses' => [
                    ['id' => '21', 'status' => 'available'],
                    ['id' => '22', 'status' => 'charging'],
                    ['id' => '23', 'status' => 'finishing'],
                    ['id' => '24', 'status' => 'preparing'],
                ],
                'tarif' => [['id_tarif' => '31', 'day_idr' => 2862.0, 'night_idr' => 2862.0, 'mata_uang' => 'IDR', 'periode_menit' => 1, 'grace_menit' => null]],
            ],
        ]]]);

        $stats = $service->hydrate();

        $this->assertSame(1, $stats['created']);
        $station = ChargingStation::where('source', 'buzz_id')->sole();
        $this->assertSame('Buzz ID', $station->provider?->name);
        $this->assertSame(1, $station->available_count);
        $this->assertSame(1, $station->charging_count);
        $this->assertSame(1, $station->finishing_count);
        $this->assertSame(2, $station->total_konektor);
        $this->assertNotNull($station->tarif); // tarif provider-native masuk

        // Masuk komposisi serving mobile (SOURCES_FETCH) — gate per provider
        // (REVISI 2026-12-01): operator harus di-approve dulu.
        \App\Models\OperatorDataDisetujui::create([
            'operator_name' => 'Buzz ID', 'disetujui_pada' => now(),
        ]);
        $this->assertSame(1, SpkluServing::baseQuery()->where('source', 'buzz_id')->count());

        // Idempoten: hydrate ulang tanpa perubahan → unchanged, tanpa duplikat.
        $ulang = $service->hydrate();
        $this->assertSame(1, $ulang['unchanged']);
        $this->assertSame(0, $ulang['pruned']);
    }

    public function test_command_import_dan_hydrate_dari_file(): void
    {
        $file = sys_get_temp_dir().'/buzz_sync_test_'.uniqid().'.json';
        File::put($file, json_encode([
            'metadata' => ['diambil_pada' => '2026-11-30T01:00:00Z', 'jumlah' => 1],
            'points' => [[
                'source' => 'buzz', 'external_id' => 4,
                'nama' => 'Kencana Tower', 'lat' => -6.2, 'lng' => 106.8,
                'operator' => 'Buzz ID', 'status' => null, 'jumlah_poin' => 2,
                'konektor' => [['nama' => 'DC', 'daya_kw' => 20.0, 'jumlah' => 2, 'status' => null]],
                'buzz' => ['evses' => [['id' => '141', 'status' => 'available'], ['id' => '142', 'status' => 'available']]],
            ]],
        ]));

        $this->artisan('spklu:sync-buzz-id', ['file' => $file])
            ->assertExitCode(0);

        $this->assertSame(1, BuzzIdPoint::count());
        $this->assertSame(1, ChargingStation::where('source', 'buzz_id')->count());

        File::delete($file);
    }

    public function test_payload_invalid_exit_1(): void
    {
        $file = sys_get_temp_dir().'/buzz_sync_test_'.uniqid().'.json';
        File::put($file, json_encode(['metadata' => []]));

        $this->artisan('spklu:sync-buzz-id', ['file' => $file])
            ->assertExitCode(1);

        $this->assertSame(0, BuzzIdPoint::count());

        File::delete($file);
    }
}
