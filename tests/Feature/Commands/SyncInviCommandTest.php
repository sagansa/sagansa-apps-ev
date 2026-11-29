<?php

namespace Tests\Feature\Commands;

use App\Models\ChargingStation;
use App\Models\InviPoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SyncInviCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_import_dan_hydrate_dari_file(): void
    {
        $file = sys_get_temp_dir().'/invi_sync_test_'.uniqid().'.json';
        File::put($file, json_encode([
            'metadata' => ['diambil_pada' => '2026-11-29T13:57:17Z', 'jumlah' => 1],
            'points' => [[
                'source' => 'invi', 'external_id' => '93f41258-f176-11ee-b8f6-02420a0000ad',
                'nama' => 'INVI Test Mall', 'lat' => -6.2, 'lng' => 106.8,
                'kota' => 'Jakarta', 'operator' => 'INVI', 'status' => 'Dalam Layanan', 'jumlah_poin' => 2,
                'konektor' => [
                    ['nama' => 'CCS2', 'daya_kw' => 100.0, 'jumlah' => 1, 'status' => 'available'],
                    ['nama' => 'CCS2', 'daya_kw' => 100.0, 'jumlah' => 1, 'status' => 'charging'],
                ],
                'invi' => [
                    'property' => ['id' => '93f41258-f176-11ee-b8f6-02420a0000ad', 'facilities' => ['CAFE']],
                    'jumlah_charger' => 1,
                    'chargers' => [[
                        'id' => '45716d66-dcd2-11f1-ba68-02420a000318',
                        'nama' => 'INVI Test Mall Charger 1',
                        'oem_serial_number' => 'INV001',
                        'model' => 'DM-3FT50',
                        'status' => 'ONLINE',
                        'operational_status' => 'AVAILABLE',
                        'konektor' => [[
                            'id' => 'conn-1', 'nama' => 'Connector 1', 'tipe' => 'CCS2',
                            'daya_kw' => 100.0, 'status' => 'AVAILABLE',
                            'tarif' => ['harga_per_kwh' => 2466.78, 'biaya_admin' => 4000.0, 'vat_energi_persen' => 5.0, 'currency' => 'IDR'],
                        ]],
                    ]],
                ],
            ]],
        ]));

        $this->artisan('spklu:sync-invi', ['file' => $file])
            ->assertExitCode(0);

        $this->assertSame(1, InviPoint::count());
        $this->assertSame(1, ChargingStation::where('source', 'invi')->count());

        // Tarif provider-native plug pertama tersaji di kanonik; breakdown
        // menyimpan biaya admin FLAT; availability dari status konektor.
        $station = ChargingStation::where('source', 'invi')->first();
        $this->assertSame(2466.78, (float) $station->tarif['harga_per_kwh']);
        $this->assertSame(4000.0, (float) $station->tarif['breakdown']['service_fee']);
        $this->assertSame(5.0, (float) $station->tarif['breakdown']['vat_energi_persen']);
        $this->assertSame(1, $station->available_count);
        $this->assertSame(1, $station->charging_count);

        // Satu box charger per charger fisik — daya plug masuk watt box.
        $this->assertSame(1, $station->chargers()->count());
        $box = $station->chargers()->first();
        $this->assertSame('100 kW', $box->watt);

        File::delete($file);
    }

    public function test_titik_tanpa_konektor_di_skip_hydrate(): void
    {
        $file = sys_get_temp_dir().'/invi_sync_test_'.uniqid().'.json';
        File::put($file, json_encode([
            'metadata' => ['diambil_pada' => '2026-11-29T13:57:17Z', 'jumlah' => 1],
            'points' => [[
                'source' => 'invi', 'external_id' => 'aa000000-0000-0000-0000-000000000001',
                'nama' => 'INVI Segera Hadir', 'lat' => -6.2, 'lng' => 106.8,
                'operator' => 'INVI', 'status' => 'Tidak Aktif', 'jumlah_poin' => 0,
                'konektor' => [],
                'invi' => ['property' => ['id' => 'aa000000-0000-0000-0000-000000000001'], 'jumlah_charger' => 0, 'chargers' => []],
            ]],
        ]));

        $this->artisan('spklu:sync-invi', ['file' => $file])
            ->assertExitCode(0);

        // Adaptor tetap menyimpan titik (snapshot = kebenaran penuh), tapi
        // tanpa konektor valid tidak layak hydrate ke serving.
        $this->assertSame(1, InviPoint::count());
        $this->assertSame(0, ChargingStation::where('source', 'invi')->count());

        File::delete($file);
    }

    public function test_payload_invalid_exit_1(): void
    {
        $file = sys_get_temp_dir().'/invi_sync_test_'.uniqid().'.json';
        File::put($file, json_encode(['metadata' => []]));

        $this->artisan('spklu:sync-invi', ['file' => $file])
            ->assertExitCode(1);

        $this->assertSame(0, InviPoint::count());

        File::delete($file);
    }

    public function test_file_tidak_ada_exit_1(): void
    {
        $this->artisan('spklu:sync-invi', ['file' => '/tmp/tidak-ada-invi.json'])
            ->assertExitCode(1);
    }

    public function test_json_rusak_exit_1(): void
    {
        $file = sys_get_temp_dir().'/invi_sync_test_'.uniqid().'.json';
        File::put($file, '{rusak');

        $this->artisan('spklu:sync-invi', ['file' => $file])
            ->assertExitCode(1);

        File::delete($file);
    }
}
