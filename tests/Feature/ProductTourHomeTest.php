<?php

namespace Tests\Feature;

use Tests\TestCase;

class ProductTourHomeTest extends TestCase
{
    public function test_homepage_renders_the_product_tour_without_map_markup(): void
    {
        $response = $this->get('/', ['Accept-Language' => 'id-ID']);

        $response->assertOk();
        $response->assertSee('Semua insight penting, terlihat dalam satu pandangan.');
        $response->assertSee('Trip Planner');
        $response->assertSee('Charging Session');
        $response->assertSee('My EV + SOH');
        $response->assertSee('product-tour-network__video');
        $response->assertSee('videos/spklu-network-tour.mp4');
        $response->assertSee('indonesia-map__city');
        $response->assertSee('id="spklu-map"', false);
        $response->assertDontSee('leaflet-container');
        $response->assertDontSee('plnLocations');
        $response->assertDontSee('filter-pln-locations');
    }

    public function test_homepage_renders_network_copy_in_indonesian(): void
    {
        $response = $this->get('/', ['Accept-Language' => 'id-ID']);

        $response->assertOk();
        $response->assertSee('Jaringan isi daya yang terus tumbuh di seluruh Indonesia.');
        $response->assertSee('Ilustrasi jangkauan — jelajahi peta lengkap di aplikasi.');
    }

    public function test_english_homepage_renders_network_copy(): void
    {
        $response = $this->get('/en');

        $response->assertOk();
        $response->assertSee('A charging network that keeps growing across Indonesia.');
    }

    public function test_legacy_map_pages_redirect_to_the_homepage(): void
    {
        foreach (['/pln-map', '/map'] as $path) {
            $response = $this->get($path);

            $response->assertStatus(302);
            $response->assertRedirect('/');
        }
    }
}
