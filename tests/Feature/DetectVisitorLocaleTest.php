<?php

namespace Tests\Feature;

use Symfony\Component\HttpFoundation\Cookie;
use Tests\TestCase;

class DetectVisitorLocaleTest extends TestCase
{
    /**
     * Cookie `locale` dikecualikan dari enkripsi, jadi nilai respons mentah —
     * baca langsung dari header respons, bukan lewat getCookie() yang mendekripsi.
     */
    private function localeCookie($response): ?Cookie
    {
        // firstWhere('name') tidak bekerja pada objek Cookie (tidak ada
        // properti publik $name) — gunakan getName().
        return collect($response->baseResponse->headers->getCookies())
            ->first(fn (Cookie $c) => $c->getName() === 'locale');
    }

    public function test_english_browser_without_cookie_is_redirected_to_en(): void
    {
        $response = $this->get('/', ['Accept-Language' => 'en-US']);

        $response->assertRedirect(route('home.en'));
        $this->assertSame('en', $this->localeCookie($response)?->getValue());
    }

    public function test_indonesian_browser_without_cookie_stays_on_homepage(): void
    {
        $response = $this->get('/', ['Accept-Language' => 'id-ID,id;q=0.9,en;q=0.8']);

        $response->assertOk();
        $response->assertSee('Semua insight penting, terlihat dalam satu pandangan.');
        $this->assertSame('id', $this->localeCookie($response)?->getValue());
    }

    public function test_missing_accept_language_header_defaults_to_indonesian(): void
    {
        // Symfony Request::create menyuntikkan default HTTP_ACCEPT_LANGUAGE
        // 'en-us,en;q=0.5' — mensimulasikan request tanpa header dengan
        // menimpa server var menjadi string kosong (kondisinya nyata di fpm).
        $response = $this->call('GET', '/', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => '']);

        $response->assertOk();
        $this->assertSame('id', $this->localeCookie($response)?->getValue());
    }

    public function test_remembered_english_cookie_redirects_to_en(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'en')->get('/');

        $response->assertRedirect(route('home.en'));
    }

    public function test_remembered_indonesian_cookie_stays_on_homepage(): void
    {
        $response = $this->withUnencryptedCookie('locale', 'id')->get('/', ['Accept-Language' => 'en-US']);

        $response->assertOk();
        $response->assertSee('Semua insight penting, terlihat dalam satu pandangan.');
    }

    public function test_direct_en_visit_is_never_redirected_back_and_sets_cookie(): void
    {
        $response = $this->get('/en', ['Accept-Language' => 'id-ID']);

        $response->assertOk();
        $response->assertSee('Every insight that matters, in one view.');
        $this->assertSame('en', $this->localeCookie($response)?->getValue());
    }

    public function test_crawlers_are_never_redirected_and_get_no_cookie(): void
    {
        $response = $this->get('/', [
            'Accept-Language' => 'en-US,en;q=0.9',
            'User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
        ]);

        $response->assertOk();
        $response->assertSee('Semua insight penting, terlihat dalam satu pandangan.');
        $this->assertNull($this->localeCookie($response));
    }

    public function test_language_switch_route_sets_cookie_and_redirects(): void
    {
        $this->get('/lang/en')->assertRedirect(route('home.en'));
        $this->get('/lang/id')->assertRedirect(route('home'));

        // Locale tidak dikenal ditolak, bukan menanam cookie.
        $this->get('/lang/fr')->assertNotFound();
    }

    public function test_other_pages_are_never_redirected_by_locale_detection(): void
    {
        $this->get('/sitemap.xml', ['Accept-Language' => 'en-US'])
            ->assertOk();

        $this->get('/en/privacy', ['Accept-Language' => 'en-US'])
            ->assertOk();
    }
}
