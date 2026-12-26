{{-- Banner persetujuan cookie + pemuatan kondisional Google Analytics/GTM.

    Kontrak perilaku (UU PDP No. 27/2022 — cookie analitik butuh persetujuan):
    - Default: GA/GTM TIDAK dimuat; Consent Mode v2 default `denied` ditanam
      sebelum skrip mana pun sehingga sinyal consent valid bagi Google.
    - "Terima": pilihan disimpan di localStorage (cookie_consent), consent
      di-update ke `granted`, GTM + gtag baru diinjeksikan.
    - "Tolak": pilihan disimpan, analytics tidak pernah dimuat; cookie
      fungsional (preferensi bahasa, session) tetap berjalan.
    - Kunjungan berikutnya: `granted` → analytics langsung dimuat tanpa banner;
      `denied` → tetap tidak dimuat; tanpa pilihan → banner muncul.

    Partial ini menggantikan snippet GTM/GA yang sebelumnya hardcoded di <head>
    layouts/main — pindah pemuatan ke sini agar benar-benar tertahan consent. --}}
@php
    $gtmId = 'GTM-NZF599BJ';
    $gaId = config('analytics.tracking_id');
    $privacyUrl = app()->isLocale('en') ? route('privacy.en') : route('privacy.short');
@endphp

<div id="cookie-consent"
     role="region"
     aria-label="{{ __('cookie.region_label') }}"
     class="cookie-consent--hidden hidden fixed inset-x-0 bottom-0 z-40 border-t border-[#d8e2e8] bg-white transition-transform duration-300 ease-out"
     style="box-shadow: 0 -18px 44px -30px rgba(15, 23, 42, 0.45);">
    <div class="container mx-auto flex flex-col gap-4 px-4 py-4 pb-[calc(1rem+env(safe-area-inset-bottom))] md:flex-row md:items-center md:justify-between md:gap-8 md:py-5">
        <div class="max-w-2xl">
            <p class="text-sm font-semibold text-[#102033]">{{ __('cookie.title') }}</p>
            <p class="mt-1 text-sm leading-relaxed text-[#526579]">
                {{ __('cookie.body') }}
                <a href="{{ $privacyUrl }}" class="font-medium text-[#004a99] underline underline-offset-2 hover:text-[#003a79]">
                    {{ app()->isLocale('en') ? 'Privacy Policy' : 'Kebijakan Privasi' }}
                </a>.
            </p>
        </div>
        <div class="flex shrink-0 items-center gap-3">
            <button id="cookie-consent-accept" type="button"
                    class="rounded-full bg-[#004a99] px-5 py-2 text-sm font-semibold text-white transition-colors duration-200 hover:bg-[#003a79]">
                {{ __('cookie.accept') }}
            </button>
            <button id="cookie-consent-deny" type="button"
                    class="rounded-full border border-[#d8e2e8] px-5 py-2 text-sm font-semibold text-[#102033] transition-colors duration-200 hover:bg-[#dfe9ee]">
                {{ __('cookie.deny') }}
            </button>
        </div>
    </div>
</div>

<script>
(function () {
    var CONSENT_KEY = 'cookie_consent';
    var GTM_ID = @js($gtmId);
    var GA_ID = @if($gaId) @js($gaId) @else null @endif;

    window.dataLayer = window.dataLayer || [];
    function gtag() { window.dataLayer.push(arguments); }
    // Stub diperlukan agar perintah consent terekam sebelum gtag.js tiba;
    // skrip resmi Google memakai dataLayer yang sama.
    window.gtag = gtag;

    // Consent Mode v2: semua kategori non-esensial default ditolak. Fungsional
    // dan keamanan boleh granted — itu bukan objek persetujuan.
    gtag('consent', 'default', {
        ad_storage: 'denied',
        ad_user_data: 'denied',
        ad_personalization: 'denied',
        analytics_storage: 'denied',
        functionality_storage: 'granted',
        security_storage: 'granted'
    });

    function readConsent() {
        try { return window.localStorage.getItem(CONSENT_KEY); } catch (e) { return null; }
    }

    function writeConsent(value) {
        try { window.localStorage.setItem(CONSENT_KEY, value); } catch (e) {
            // Penyimpanan tidak tersedia (mode privat dsb.) — banner akan
            // muncul lagi di kunjungan berikutnya, itu perilaku yang benar.
        }
    }

    function injectScript(src) {
        var script = document.createElement('script');
        script.async = true;
        script.src = src;
        document.head.appendChild(script);
    }

    var analyticsLoaded = false;
    function loadAnalytics() {
        if (analyticsLoaded) return;
        analyticsLoaded = true;
        injectScript('https://www.googletagmanager.com/gtm.js?id=' + GTM_ID);
        if (GA_ID) {
            injectScript('https://www.googletagmanager.com/gtag/js?id=' + GA_ID);
            gtag('config', GA_ID);
        }
    }

    function grantConsent() {
        gtag('consent', 'update', {
            ad_storage: 'granted',
            ad_user_data: 'granted',
            ad_personalization: 'granted',
            analytics_storage: 'granted'
        });
        loadAnalytics();
    }

    // Tolak tetap mengirim consent update `denied`: belt-and-braces agar tag
    // lain yang kebetulan sudah aktif di container tidak menembak.
    function denyConsent() {
        gtag('consent', 'update', {
            ad_storage: 'denied',
            ad_user_data: 'denied',
            ad_personalization: 'denied',
            analytics_storage: 'denied'
        });
    }

    var banner = document.getElementById('cookie-consent');

    function showBanner() {
        if (!banner) return;
        banner.classList.remove('hidden');
        // Paksa reflow agar transisi transform benar-benar berjalan.
        void banner.offsetHeight;
        banner.classList.remove('cookie-consent--hidden');
    }

    function hideBanner() {
        if (!banner) return;
        banner.classList.add('cookie-consent--hidden');
        window.setTimeout(function () { banner.classList.add('hidden'); }, 300);
    }

    var acceptButton = document.getElementById('cookie-consent-accept');
    var denyButton = document.getElementById('cookie-consent-deny');

    if (acceptButton) {
        acceptButton.addEventListener('click', function () {
            writeConsent('granted');
            hideBanner();
            grantConsent();
        });
    }

    if (denyButton) {
        denyButton.addEventListener('click', function () {
            writeConsent('denied');
            hideBanner();
            denyConsent();
        });
    }

    var savedConsent = readConsent();
    if (savedConsent === 'granted') {
        grantConsent();
    } else if (!savedConsent) {
        showBanner();
    }
})();
</script>
