<?php

use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\AppDownloadController;
use App\Http\Controllers\EmailLinkVerificationController;
use App\Http\Controllers\EvController;
use App\Http\Controllers\PlnChargerLocationController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\TesterExportController;
use App\Http\Controllers\YouTubeCollectionController;
use App\Http\Middleware\RedirectPublicPages;
use Illuminate\Support\Facades\Route;
use Laravel\Jetstream\Http\Controllers\Livewire\PrivacyPolicyController;
use Laravel\Jetstream\Http\Controllers\Livewire\TermsOfServiceController;

// Route::get('/', function () {
//     return view('ev
//     ');
// });

Route::middleware([
    'auth:sanctum',
    config('jetstream.auth_session'),
    'verified',
])->group(function () {
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');
});

// Export CSV tester (Closed Testing) — role admin dicek di controller.
Route::get('/admin/testers/export', [TesterExportController::class, 'csv'])
    ->middleware('auth:sanctum')
    ->name('admin.testers.export');

// Verifikasi email via link sekali-tap bawaan Laravel (kontrak MustVerifyEmail):
// notifikasi VerifyEmail membangun URL bertanda tangan atas nama route
// 'verification.verify' ({id}/{hash sha1 email} + expires). Path dipertahankan
// agar link dari email lama tetap sah. Publik — signature URL mengotentikasi,
// tanpa session web, karena penerima adalah user aplikasi mobile yang belum login.
Route::get('/email/verify-link/{id}/{hash}', [EmailLinkVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:10,1'])
    ->name('verification.verify');

// Permintaan penghapusan akun tersedia tanpa login, termasuk akun OAuth.
Route::get('/account-deletion', [AccountDeletionController::class, 'showRequestForm'])
    ->name('account-deletion.request-form');
Route::post('/account-deletion/request', [AccountDeletionController::class, 'requestDeletion'])
    ->middleware('throttle:5,1')
    ->name('account-deletion.request');
Route::get('/account-deletion/confirm/{id}/{hash}', [AccountDeletionController::class, 'showConfirmation'])
    ->middleware(['signed', 'throttle:5,1'])
    ->name('account-deletion.confirm');
Route::post('/account-deletion/confirm/{id}/{hash}', [AccountDeletionController::class, 'confirm'])
    ->middleware(['signed', 'throttle:5,1'])
    ->name('account-deletion.confirm.post');

Route::get('/', [EvController::class, 'index'])->name('home');

// Versi Bahasa Inggris homepage product-tour. Copy diambil dari lang/en/tour.php;
// hreflang di layouts.main menghubungkan kedua versi untuk SEO.
Route::get('/en', [EvController::class, 'indexEn'])->name('home.en');

// Pemilih bahasa manual: menanam cookie ingatan lalu mengarahkan ke homepage
// bahasa tujuan. Locale divalidasi agar path lain tidak dipakai untuk set cookie.
Route::get('/lang/{locale}', function (string $locale) {
    abort_unless(in_array($locale, ['id', 'en'], true), 404);

    $target = $locale === 'en' ? route('home.en') : route('home');

    return redirect()->to($target)->withCookie(cookie(\App\Http\Middleware\DetectVisitorLocale::COOKIE, $locale, 60 * 24 * 365));
})->name('lang.switch');

// QR pintar download app — konten QR di popup desktop mengarah ke sini agar
// OS ponsel pemindai dideteksi saat link dibuka (lihat AppDownloadController).
Route::get('/download', AppDownloadController::class)->name('app.download');

// Route::get('/', [PlnChargerLocationController::class, 'index'])->name('home');
// Halaman publik situs marketing dibungkus RedirectPublicPages (spec
// docs/superpowers/specs/2026-11-19-protect-public-pages-remove-signup-design.md):
// akses manual dialihkan 302 ke homepage; hanya homepage & /admin/login
// yang boleh diakses publik. Endpoint AJAX homepage di bawah sengaja
// di luar grup karena masih dipakai halaman `/`.
Route::middleware(RedirectPublicPages::class)->group(function () {
    Route::get('/pln-map', [EvController::class, 'plnMap'])->name('pln-map');
    Route::get('/map', [EvController::class, 'map'])->name('map');
    Route::get('/providers', [EvController::class, 'providers'])->name('providers');
    Route::get('/products', [EvController::class, 'products'])->name('products');
    Route::get('/contact', [EvController::class, 'contact'])->name('contact');
    Route::get('/training', [EvController::class, 'training'])->name('training');
    Route::get('/chargers', [EvController::class, 'chargers'])->name('chargers');
    Route::get('/pln-chargers', [EvController::class, 'plnChargers'])->name('pln-chargers');

    // YouTube Collection Routes
    Route::get('/youtube', [YouTubeCollectionController::class, 'index'])->name('youtube.index');
    Route::get('/youtube/{id}', [YouTubeCollectionController::class, 'show'])->name('youtube.show');

    // Show Find Nearby Chargers Page
    Route::get('/find-nearby-chargers', [EvController::class, 'showFindNearbyChargers'])->name('find.nearby.chargers.page');
});

Route::get('/get-cities/{province}', [EvController::class, 'getCities'])->name('get.cities');
Route::get('/get-type-chargers/{current}', [EvController::class, 'getTypeChargers'])->name('get.type.chargers');
Route::get('/get-power-chargers/{type}', [EvController::class, 'getPowerChargers'])->name('get.power.chargers');
Route::get('/get-provider-details/{provider}', [EvController::class, 'getProviderDetails']);
Route::get('/filter-pln-locations/{chargingType?}/{locationCategory?}', [EvController::class, 'filterPlnLocations'])->name('filter.pln.locations');

// Address Search Route
Route::post('/search-address', [EvController::class, 'searchAddress'])->name('search.address');

// Find Nearby Chargers Route
Route::post('/find-nearby-chargers', [EvController::class, 'findNearbyChargers'])->name('find.nearby.chargers');

// Sitemap
Route::get('/sitemap.xml', [SitemapController::class, 'index'])->name('sitemap');

// Syarat & Ketentuan + Kebijakan Privasi — URL pendek untuk link paywall
// (wajib bagi auto-renewable subscription — App Store Guideline 3.1.2).
// Alih ke controller Jetstream yang sama dengan /terms-of-service & /privacy-policy.
Route::get('/terms', [TermsOfServiceController::class, 'show'])
    ->name('terms.short');
Route::get('/privacy', [PrivacyPolicyController::class, 'show'])
    ->name('privacy.short');

// Versi Bahasa Inggris kebijakan privasi — untuk reviewer App Store dan
// pengguna UI Inggris. Statis: teks ditulis langsung di view (terjemahan
// setia dari policy.blade.php), sehingga tidak lewat controller Jetstream.
// Harus tetap di luar grup RedirectPublicPages.
Route::get('/en/privacy', fn () => view('policy-en'))->name('privacy.en');
