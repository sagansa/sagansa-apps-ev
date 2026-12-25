<?php

namespace Tests\Feature;

use Tests\TestCase;

class SeoDiscoverabilityTest extends TestCase
{
    public function test_homepage_has_canonical_social_metadata_visible_faq_and_screenshots(): void
    {
        $response = $this->get('/', ['Accept-Language' => 'id-ID']);

        $response->assertOk()
            ->assertSee('<title>EV Charge ID — Semua Kebutuhan EV dalam Satu Cockpit</title>', false)
            ->assertSee('<link rel="canonical" href="http://localhost/">', false)
            ->assertSee('name="description"', false)
            ->assertSee('property="og:title"', false)
            ->assertSee('property="og:description"', false)
            ->assertSee('property="og:image" content="http://localhost/images/seo/ev-charge-id-og.jpg"', false)
            ->assertSee('name="twitter:card" content="summary_large_image"', false)
            ->assertSee('name="twitter:image" content="http://localhost/images/seo/ev-charge-id-og.jpg"', false)
            ->assertSee('EV Charge ID', false)
            ->assertSee('id="faq"', false)
            ->assertSee('images/product-tour/trip-planner.png', false)
            ->assertSee('images/product-tour/charging-session.png', false)
            ->assertSee('images/product-tour/my-ev-cockpit.png', false);

        $html = $response->getContent();
        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);
        $this->assertNotEmpty($matches[1] ?? null, 'Homepage must include a JSON-LD script.');
        $jsonLd = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('https://schema.org', $jsonLd['@context']);
        $this->assertSame(['Organization', 'WebSite', 'SoftwareApplication', 'FAQPage'], array_column($jsonLd['@graph'], '@type'));
        $mainEntity = $jsonLd['@graph'][3]['mainEntity'];
        $this->assertCount(8, $mainEntity);
        // FAQ harus mencerminkan search intent pengguna EV di Google.
        $questions = array_column($mainEntity, 'name');
        $this->assertContains('Di mana lokasi SPKLU terdekat?', $questions);
        $this->assertContains('Berapa tarif charging di SPKLU?', $questions);
        $this->assertContains('Bagaimana cara mengecek kesehatan baterai mobil listrik (SOH)?', $questions);
    }

    public function test_robots_file_is_plain_text_and_points_to_sitemap(): void
    {
        $robots = file_get_contents(public_path('robots.txt'));

        $this->assertNotFalse($robots);
        $this->assertStringStartsWith('User-agent: *', $robots);
        $this->assertStringContainsString('Allow: /', $robots);
        $this->assertStringContainsString('Disallow: /admin/', $robots);
        $this->assertStringContainsString('Disallow: /api/', $robots);
        $this->assertStringContainsString('Disallow: /storage/', $robots);
        $this->assertMatchesRegularExpression('/^Sitemap: https?:\/\/[^\s]+\/sitemap\.xml$/m', $robots);
        $this->assertStringNotContainsString('<html', strtolower($robots));
    }

    public function test_sitemap_lists_both_language_homepages(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk()->assertHeader('Content-Type', 'application/xml');
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml, 'Sitemap must be valid XML.');
        // $xml->url->loc hanya membaca <loc> <url> pertama — iterasi semua node.
        $locations = [];
        foreach ($xml->url as $url) {
            $locations[] = (string) $url->loc;
        }

        $this->assertSame(['http://localhost/', 'http://localhost/en'], $locations);
        foreach (['/map', '/pln-map', '/download'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $response->getContent());
        }
    }

    public function test_english_homepage_is_served_at_en_with_hreflang_pairing(): void
    {
        $response = $this->get('/en');

        $response->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('<title>EV Charge ID — Everything Your EV Needs in One Cockpit</title>', false)
            ->assertSee('Every insight that matters, in one view.', false)
            ->assertSee('Where is the nearest EV charging station in Indonesia?', false)
            ->assertSee('property="og:locale" content="en_US"', false)
            ->assertSee('<link rel="alternate" hreflang="id" href="http://localhost/">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="http://localhost/en">', false)
            ->assertSee('<link rel="alternate" hreflang="x-default" href="http://localhost/">', false)
            ->assertDontSee('Semua insight penting', false);

        $html = $response->getContent();
        preg_match('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);
        $jsonLd = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
        $mainEntity = $jsonLd['@graph'][3]['mainEntity'];
        $this->assertCount(8, $mainEntity);
        $this->assertContains('Where is the nearest EV charging station in Indonesia?', array_column($mainEntity, 'name'));
    }

    public function test_indonesian_homepage_declares_indonesian_locale_and_hreflang(): void
    {
        $response = $this->get('/', ['Accept-Language' => 'id-ID']);

        $response->assertOk()
            ->assertSee('<html lang="id">', false)
            ->assertSee('property="og:locale" content="id_ID"', false)
            ->assertSee('property="og:locale:alternate" content="en_US"', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="http://localhost/en">', false);
    }

    public function test_map_routes_remain_redirected_to_homepage(): void
    {
        $this->get('/map')->assertRedirect(route('home'));
        $this->get('/pln-map')->assertRedirect(route('home'));
    }
}
