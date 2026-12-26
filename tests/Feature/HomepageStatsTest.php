<?php

namespace Tests\Feature;

use App\Models\ChargingStation;
use App\Models\Provider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Homepage product-tour: stat rail + modal detail.
 * - Ketiga tile dirender dengan angka dari PublicSpkluStatsService.
 * - Modal dirender SSR tersembunyi (role="dialog"); JS yang menampilkan blok
 *   sesuai tile dan mengelola fokus.
 */
class HomepageStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_menampilkan_stat_rail_dan_modal(): void
    {
        $provider = Provider::create(['name' => 'Voltron', 'status' => 1, 'public' => 1]);
        ChargingStation::create([
            'source' => 'pln',
            'source_station_id' => uniqid('', true),
            'nama_lokasi' => 'SPKLU Uji',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'provider_id' => $provider->id,
            'provider_name' => $provider->name,
            'availability_level' => 'unknown',
        ]);

        // Accept-Language id: tanpa header, Symfony test client mengirim
        // 'en-us' default sehingga middleware locale mengalihkan / ke /en.
        $response = $this->get(route('home'), ['Accept-Language' => 'id']);

        $response->assertOk();
        $response->assertSee('data-stats-trigger="locations"', false);
        $response->assertSee('data-stats-trigger="charging"', false);
        $response->assertSee('data-stats-trigger="providers"', false);
        $response->assertSee('id="stats-modal"', false);
        $response->assertSee('role="dialog"', false);
        $response->assertSee('aria-modal="true"', false);
        $response->assertSee('aria-haspopup="dialog"', false);
        $response->assertSee('data-stats-close', false);
        $response->assertSee('data-stats-panel="providers"', false);
        $response->assertSee('__value">1</span>', false); // angka lokasi exact, format id → "1"
        $response->assertSee('Voltron', false);

        // Versi Inggris memakai view yang sama — harus juga oke.
        $this->get(route('home.en'))->assertOk();
    }

    public function test_section_download_tetap_memuat_badge_dan_qr(): void
    {
        $response = $this->get(route('home'), ['Accept-Language' => 'id']);

        $response->assertOk();
        $response->assertSee('Google_Play_Store_badge_EN.svg', false);
        $response->assertSee('Download_on_the_App_Store_Badge.svg', false);
        $response->assertSee('qrserver.com', false);
    }
}
