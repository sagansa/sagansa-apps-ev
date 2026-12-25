<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deteksi bahasa default pengunjung untuk homepage dua bahasa (/ dan /en).
 *
 * Urutan keputusan:
 *  1. Cookie `locale` — ingatan pilihan/kunjungan sebelumnya (id atau en).
 *  2. Tanpa cookie: header Accept-Language browser (Laravel parse kualitas
 *     Q-nya); array diberi urutan ['id', 'en'] agar pengunjung tanpa header
 *     (termasuk sebagian besar crawler) mendapat Bahasa Indonesia sebagai default.
 *  3. Crawler (Googlebot dkk.) dilewati sepenuhnya — Google menuntut URL
 *     per bahasa tetap bisa diakses bot; sinyal bahasa untuk mesin pencari
 *     diserahkan ke hreflang, bukan redirect berbasis UA.
 *
 * Deteksi hanya berlaku di `/` (redirect ke /en bila bahasa Inggris) dan
 * /en (menanam cookie ingatan). /en adalah URL eksplisit dan tidak pernah
 * dialihkan balik ke /.
 */
class DetectVisitorLocale
{
    public const COOKIE = 'locale';

    private const COOKIE_MINUTES = 60 * 24 * 365; // 1 tahun

    public function handle(Request $request, Closure $next): Response
    {
        $isHomepage = $request->is('/');
        $isEnglish = $request->is('en');

        if (! $isHomepage && ! $isEnglish) {
            return $next($request);
        }

        $isBot = (bool) preg_match(
            '/bot|crawl|slurp|spider|facebookexternalhit|whatsapp|telegrambot|preview/i',
            (string) $request->userAgent()
        );
        $cookie = $request->cookie(self::COOKIE);

        // /en selalu disajikan langsung; kunjungan langsung ke /en menjadi
        // pilihan bahasa yang diingat untuk kunjungan berikutnya.
        if ($isEnglish) {
            $response = $next($request);

            if ($cookie === null && ! $isBot) {
                $response->headers->setCookie(cookie(self::COOKIE, 'en', self::COOKIE_MINUTES));
            }

            return $response;
        }

        if ($cookie === 'en' && ! $isBot) {
            return redirect()->to(route('home.en'), 302);
        }

        // Array berurutan id dulu. Tanpa header Accept-Language, Symfony
        // default-nya 'en' — header kosong diperlakukan sebagai Bahasa Indonesia.
        $acceptLanguage = $request->header('Accept-Language');
        $preferred = filled($acceptLanguage)
            ? $request->getPreferredLanguage(['id', 'en'])
            : 'id';

        if ($cookie === null && ! $isBot && $preferred === 'en') {
            return redirect()
                ->to(route('home.en'), 302)
                ->withCookie(cookie(self::COOKIE, 'en', self::COOKIE_MINUTES));
        }

        $response = $next($request);

        if ($cookie === null && ! $isBot) {
            $response->headers->setCookie(cookie(self::COOKIE, 'id', self::COOKIE_MINUTES));
        }

        return $response;
    }
}
