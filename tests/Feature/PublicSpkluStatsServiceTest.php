<?php

namespace Tests\Feature;

use App\Models\ChargingStation;
use App\Models\ChargingStationCharger;
use App\Models\ChargingStationConnector;
use App\Models\Provider;
use App\Services\PublicSpkluStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Angka publik homepage: lokasi = stasiun serving (komposisi SpkluServing),
 * charging = seluruh konektor (granular ESDM + box tanpa baris konektor),
 * rincian tipe konektor dinormalisasi dari nama konektor/box.
 */
class PublicSpkluStatsServiceTest extends TestCase
{
    use RefreshDatabase;

    private function station(Provider $provider, array $overrides = []): ChargingStation
    {
        return ChargingStation::create(array_merge([
            'source' => 'pln',
            'source_station_id' => uniqid('', true),
            'nama_lokasi' => 'SPKLU Uji Stats',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'type_charge' => 'Fast Charging',
            'total_charger' => 1,
            'total_konektor' => 0,
            'provider_id' => $provider->id,
            'provider_name' => $provider->name,
            'availability_level' => 'unknown',
        ], $overrides));
    }

    private function provider(string $name, int $status = 1): Provider
    {
        return Provider::create(['name' => $name, 'status' => $status, 'public' => 1]);
    }

    private function box(ChargingStation $station, string $nama, int $jumlahKonektor, string $typeCharge = 'Medium Charging'): ChargingStationCharger
    {
        return ChargingStationCharger::create([
            'station_id' => $station->id,
            'nama' => $nama,
            'type_charge' => $typeCharge,
            'jumlah_charger' => 1,
            'jumlah_konektor' => $jumlahKonektor,
        ]);
    }

    public function test_angka_lokasi_charging_dan_rincian_tipe(): void
    {
        $a = $this->provider('Voltron');
        $b = $this->provider('Terra Charge');

        // Provider A — stasiun dengan konektor granular (pola ESDM).
        $st1 = $this->station($a);
        $box1 = $this->box($st1, 'ABB', 3, 'Fast Charging');
        ChargingStationConnector::create(['charger_id' => $box1->id, 'nama_konektor' => 'CCS2']);
        ChargingStationConnector::create(['charger_id' => $box1->id, 'nama_konektor' => 'CCS2']);
        ChargingStationConnector::create(['charger_id' => $box1->id, 'nama_konektor' => 'AC (Tipe 2)']);
        $st1->update(['total_konektor' => 3]);

        // Provider A — stasiun kedua, box tanpa baris konektor (pola provider fetch).
        $st3 = $this->station($a);
        $this->box($st3, 'Type 2', 2, 'Fast Charging');
        $st3->update(['total_konektor' => 2]);

        // Provider B — satu stasiun.
        $st2 = $this->station($b, ['type_charge' => 'Medium Charging']);
        $this->box($st2, 'Type 2', 3, 'Medium Charging');
        $st2->update(['total_konektor' => 3]);

        // Stasiun serving milik provider nonaktif — tetap dihitung lokasi/charging,
        // tapi provider-nya tidak masuk daftar.
        $c = $this->provider('Stroom', 0);
        $st4 = $this->station($c);
        $this->box($st4, 'Type 2', 1);
        $st4->update(['total_konektor' => 1]);

        // Stasiun non-serving (source esdm, gate default off) — tidak dihitung.
        $this->station($a, ['source' => 'esdm']);

        $stats = app(PublicSpkluStatsService::class)->summary();

        $this->assertSame(4, $stats['locations']);
        $this->assertSame(9, $stats['charging']);

        $this->assertSame(
            [
                ['key' => 'type2', 'label' => 'Type 2 (AC)', 'count' => 7],
                ['key' => 'ccs2', 'label' => 'CCS2', 'count' => 2],
            ],
            $stats['charging_types']
        );

        // Rincian tier kecepatan dihitung per stasiun serving, urut
        // slow → medium → fast → ultra fast → lainnya (spec §Batasan data).
        // Fixture: st1, st3, st4 = Fast Charging; st2 = Medium Charging.
        $this->assertSame(
            [
                ['key' => 'medium', 'label' => 'Medium Charging', 'count' => 1],
                ['key' => 'fast', 'label' => 'Fast Charging', 'count' => 3],
            ],
            $stats['charging_tiers']
        );

        // Provider nonaktif (Stroom) tidak masuk; urutan location_count DESC.
        $this->assertSame(2, $stats['provider_count']);
        $this->assertSame('Voltron', $stats['providers'][0]['name']);
        $this->assertSame(2, $stats['providers'][0]['location_count']);
        $this->assertSame(2, $stats['providers'][0]['charger_count']);
        $this->assertSame('Terra Charge', $stats['providers'][1]['name']);
        $this->assertSame(1, $stats['providers'][1]['location_count']);
    }

    public function test_angka_nol_bila_belum_ada_data(): void
    {
        $stats = app(PublicSpkluStatsService::class)->summary();

        $this->assertSame(0, $stats['locations']);
        $this->assertSame(0, $stats['charging']);
        $this->assertSame([], $stats['charging_types']);
        $this->assertSame([], $stats['charging_tiers']);
        $this->assertSame(0, $stats['provider_count']);
        $this->assertSame([], $stats['providers']);
    }

    public function test_hasil_di_cache_dan_konsisten(): void
    {
        $service = app(PublicSpkluStatsService::class);

        $pertama = $service->summary();
        $kedua = $service->summary();

        $this->assertSame($pertama, $kedua);
        $this->assertNotNull(\Illuminate\Support\Facades\Cache::get(
            PublicSpkluStatsService::CACHE_PREFIX.config('spklu.serving_source')
        ));
    }

    public function test_query_gagal_mengembalikan_payload_nol_dan_mencatat_log(): void
    {
        \Illuminate\Support\Facades\Log::spy();

        $service = new class extends PublicSpkluStatsService
        {
            public function compute(): array
            {
                throw new \RuntimeException('database tidak tersedia');
            }
        };

        $stats = $service->summary();

        $this->assertSame(0, $stats['locations']);
        $this->assertSame(0, $stats['charging']);
        $this->assertSame([], $stats['charging_types']);
        $this->assertSame([], $stats['charging_tiers']);
        $this->assertSame(0, $stats['provider_count']);
        $this->assertSame([], $stats['providers']);
        $this->assertNotEmpty($stats['generated_at']);

        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->atLeast()->once();
    }

    public function test_formatter_angka_mengikuti_locale(): void
    {
        $service = app(PublicSpkluStatsService::class);

        app()->setLocale('id');
        $this->assertSame('12.480', $service->format(12480));

        app()->setLocale('en');
        $this->assertSame('12,480', $service->format(12480));
        $this->assertSame('0', $service->format(0));
    }
}
