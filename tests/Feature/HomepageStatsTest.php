<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Homepage product-tour: stat rail + panel disclosure. Assertion badge
 * menjamin refactor partial TIDAK mengubah perilaku section #download.
 */
class HomepageStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_section_download_tetap_memuat_badge_dan_qr(): void
    {
        $response = $this->get(route('home'), ['Accept-Language' => 'id']);

        $response->assertOk();
        $response->assertSee('Google_Play_Store_badge_EN.svg', false);
        $response->assertSee('Download_on_the_App_Store_Badge.svg', false);
        $response->assertSee('qrserver.com', false);
    }
}
