<?php

namespace Tests\Feature\Commands;

use App\Models\ChargingStation;
use App\Models\TerraChargePoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SyncTerraChargeCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_import_dan_hydrate_dari_file(): void
    {
        $file = sys_get_temp_dir().'/terra_sync_test_'.uniqid().'.json';
        File::put($file, json_encode([
            'metadata' => ['diambil_pada' => '2026-11-28T23:30:00Z', 'jumlah' => 1],
            'points' => [[
                'source' => 'terra_charge', 'external_id' => 'terra-charge-777',
                'nama' => 'Terra Test Mall', 'lat' => -6.2, 'lng' => 106.8,
                'operator' => 'Terra Charge', 'status' => null, 'jumlah_poin' => 1,
                'konektor' => [['nama' => 'TYPE2', 'daya_kw' => 22.0, 'jumlah' => 1, 'status' => 'Available']],
                'terra_charge' => [
                    'chargers' => [], 'harga' => [],
                    'harga_stasiun' => ['price_per_unit_ac' => 2475.0, 'currency' => 'Rp'],
                ],
            ]],
        ]));

        $this->artisan('spklu:sync-terra-charge', ['file' => $file])
            ->assertExitCode(0);

        $this->assertSame(1, TerraChargePoint::count());
        $this->assertSame(1, ChargingStation::where('source', 'terra_charge')->count());

        File::delete($file);
    }

    public function test_payload_invalid_exit_1(): void
    {
        $file = sys_get_temp_dir().'/terra_sync_test_'.uniqid().'.json';
        File::put($file, json_encode(['metadata' => []]));

        $this->artisan('spklu:sync-terra-charge', ['file' => $file])
            ->assertExitCode(1);

        $this->assertSame(0, TerraChargePoint::count());

        File::delete($file);
    }

    public function test_file_tidak_ada_exit_1(): void
    {
        $this->artisan('spklu:sync-terra-charge', ['file' => '/tmp/tidak-ada-terra.json'])
            ->assertExitCode(1);
    }

    public function test_json_rusak_exit_1(): void
    {
        $file = sys_get_temp_dir().'/terra_sync_test_'.uniqid().'.json';
        File::put($file, '{rusak');

        $this->artisan('spklu:sync-terra-charge', ['file' => $file])
            ->assertExitCode(1);

        File::delete($file);
    }
}
