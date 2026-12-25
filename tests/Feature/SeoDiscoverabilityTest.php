<?php

namespace Tests\Feature;

use Tests\TestCase;

class SeoDiscoverabilityTest extends TestCase
{
    public function test_homepage_has_canonical_social_metadata_visible_faq_and_screenshots(): void
    {
        $response = $this->get('/');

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

    public function test_sitemap_contains_only_indexable_public_homepage(): void
    {
        $response = $this->get('/sitemap.xml');

        $response->assertOk()->assertHeader('Content-Type', 'application/xml');
        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml, 'Sitemap must be valid XML.');
        $locations = array_map('strval', (array) $xml->url->loc);

        $this->assertSame(['http://localhost/'], $locations);
        foreach (['/map', '/pln-map', '/download'] as $excluded) {
            $this->assertStringNotContainsString($excluded, $response->getContent());
        }
    }

    public function test_map_routes_remain_redirected_to_homepage(): void
    {
        $this->get('/map')->assertRedirect(route('home'));
        $this->get('/pln-map')->assertRedirect(route('home'));
    }
}
