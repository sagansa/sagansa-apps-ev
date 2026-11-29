<?php

namespace Tests\Feature\Commands;

use App\Models\ChargingStation;
use App\Models\IgreenPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SyncIgreenCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_import_dan_hydrate_dari_file(): void
    {
        $file = sys_get_temp_dir().'/igreen_sync_test_'.uniqid().'.json';
        File::put($file, json_encode([
            'metadata' => ['diambil_pada' => '2026-11-28T02:20:42Z', 'jumlah' => 1],
            'points' => [[
                'source' => 'igreen', 'external_id' => '000140479801',
                'nama' => 'iGreen Test Mall', 'lat' => -6.2, 'lng' => 106.8,
                'operator' => 'iGreen+', 'status' => 'Dalam Layanan', 'jumlah_poin' => 4,
                'konektor' => [['nama' => 'CCS2', 'daya_kw' => null, 'jumlah' => 4, 'status' => null]],
                'igreen' => [
                    'sta_status' => 50,
                    'gun' => ['dc_total' => 4, 'dc_free' => 2, 'dc_charging' => 1, 'ac_total' => 0, 'ac_free' => 0, 'ac_charging' => 0],
                    'currency' => 'IDR',
                    'harga' => [['mulai' => '07:00', 'selesai' => '24:00', 'dc_kwh_idr' => 2467.0, 'dc_servis_idr' => 0.0, 'ac_kwh_idr' => 2467.0, 'ac_servis_idr' => 0.0]],
                    'jam_operasional' => '24 jam',
                ],
            ]],
        ]));

        $this->artisan('spklu:sync-igreen', ['file' => $file])
            ->assertExitCode(0);

        $this->assertSame(1, IgreenPoint::count());
        $this->assertSame(1, ChargingStation::where('source', 'igreen')->count());

        // Tarif provider-native slot harga pertama tersaji di kanonik + jadwal
        // time-of-use verbatim di breakdown; availability dari blob gun.
        $station = ChargingStation::where('source', 'igreen')->first();
        $this->assertSame(2467.0, (float) $station->tarif['harga_per_kwh']);
        $this->assertSame(0.0, (float) $station->tarif['breakdown']['service_fee']);
        $this->assertSame('07:00', $station->tarif['breakdown']['jadwal'][0]['mulai']);
        $this->assertSame(2, $station->available_count);
        $this->assertSame(1, $station->charging_count);

        File::delete($file);
    }

    public function test_titik_tanpa_konektor_di_skip_hydrate(): void
    {
        $file = sys_get_temp_dir().'/igreen_sync_test_'.uniqid().'.json';
        File::put($file, json_encode([
            'metadata' => ['diambil_pada' => '2026-11-28T02:20:42Z', 'jumlah' => 1],
            'points' => [[
                'source' => 'igreen', 'external_id' => '000140477501',
                'nama' => 'iGreen Pembangunan', 'lat' => -6.2, 'lng' => 106.8,
                'operator' => 'iGreen+', 'status' => 'Dalam Pembangunan', 'jumlah_poin' => 0,
                'konektor' => [],
                'igreen' => ['sta_status' => 60, 'gun' => ['dc_total' => 0, 'dc_free' => 0, 'dc_charging' => 0, 'ac_total' => 0, 'ac_free' => 0, 'ac_charging' => 0], 'harga' => []],
            ]],
        ]));

        $this->artisan('spklu:sync-igreen', ['file' => $file])
            ->assertExitCode(0);

        // Adaptor tetap menyimpan titik (snapshot = kebenaran penuh), tapi
        // tanpa konektor valid tidak layak hydrate ke serving.
        $this->assertSame(1, IgreenPoint::count());
        $this->assertSame(0, ChargingStation::where('source', 'igreen')->count());

        File::delete($file);
    }

    public function test_payload_invalid_exit_1(): void
    {
        $file = sys_get_temp_dir().'/igreen_sync_test_'.uniqid().'.json';
        File::put($file, json_encode(['metadata' => []]));

        $this->artisan('spklu:sync-igreen', ['file' => $file])
            ->assertExitCode(1);

        $this->assertSame(0, IgreenPoint::count());

        File::delete($file);
    }

    public function test_file_tidak_ada_exit_1(): void
    {
        $this->artisan('spklu:sync-igreen', ['file' => '/tmp/tidak-ada-igreen.json'])
            ->assertExitCode(1);
    }

    public function test_json_rusak_exit_1(): void
    {
        $file = sys_get_temp_dir().'/igreen_sync_test_'.uniqid().'.json';
        File::put($file, '{rusak');

        $this->artisan('spklu:sync-igreen', ['file' => $file])
            ->assertExitCode(1);

        File::delete($file);
    }
}
