<?php

namespace Tests\Feature\Commands;

use App\Models\ChargingStation;
use App\Models\EchargeIntlPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SyncEchargeIntlCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_import_dan_hydrate_dari_file(): void
    {
        $file = sys_get_temp_dir().'/echarge_sync_test_'.uniqid().'.json';
        File::put($file, json_encode([
            'metadata' => ['diambil_pada' => '2026-11-28T02:20:44Z', 'jumlah' => 1],
            'points' => [[
                'source' => 'echarge_intl', 'external_id' => '27777',
                'nama' => 'E-Charge Test Mall', 'lat' => -6.2, 'lng' => 106.8,
                'operator' => 'E-Charge International', 'status' => null, 'jumlah_poin' => 2,
                'konektor' => [['nama' => 'GBT', 'daya_kw' => null, 'jumlah' => 2, 'status' => null]],
                'echarge' => ['elect_fee_idr' => 1444.0, 'service_fee_idr' => 756.0],
            ]],
        ]));

        $this->artisan('spklu:sync-echarge-intl', ['file' => $file])
            ->assertExitCode(0);

        $this->assertSame(1, EchargeIntlPoint::count());
        $this->assertSame(1, ChargingStation::where('source', 'echarge_intl')->count());

        // Tarif provider-native elect_fee_idr/service_fee_idr tersaji di kanonik
        // (cast float — JSON decode kembalikan angka bulat sebagai int).
        $station = ChargingStation::where('source', 'echarge_intl')->first();
        $this->assertSame(1444.0, (float) $station->tarif['harga_per_kwh']);
        $this->assertSame(756.0, (float) $station->tarif['breakdown']['service_fee']);

        File::delete($file);
    }

    public function test_payload_invalid_exit_1(): void
    {
        $file = sys_get_temp_dir().'/echarge_sync_test_'.uniqid().'.json';
        File::put($file, json_encode(['metadata' => []]));

        $this->artisan('spklu:sync-echarge-intl', ['file' => $file])
            ->assertExitCode(1);

        $this->assertSame(0, EchargeIntlPoint::count());

        File::delete($file);
    }

    public function test_file_tidak_ada_exit_1(): void
    {
        $this->artisan('spklu:sync-echarge-intl', ['file' => '/tmp/tidak-ada-echarge.json'])
            ->assertExitCode(1);
    }

    public function test_json_rusak_exit_1(): void
    {
        $file = sys_get_temp_dir().'/echarge_sync_test_'.uniqid().'.json';
        File::put($file, '{rusak');

        $this->artisan('spklu:sync-echarge-intl', ['file' => $file])
            ->assertExitCode(1);

        File::delete($file);
    }
}
