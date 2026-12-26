{{-- Badge store + QR download aplikasi EV Charge ID — dipakai section
     #download dan panel stat rail. Bila URL store belum diisi, fallback ke
     halaman pintar /download (perilaku lama dipertahankan). --}}
@php
    $downloadSetting = \App\Models\AppDownloadSetting::current();
    $qrUrl = rtrim(config('app.url'), '/').'/#download';
@endphp
<div class="product-tour-download__badges" aria-label="{{ __('tour.download.badges_aria') }}">
    <a href="{{ filled($downloadSetting->android_url) ? $downloadSetting->android_url : route('app.download') }}"
       target="_blank" rel="noopener noreferrer" aria-label="{{ __('tour.download.play_aria') }}">
        <img src="{{ asset('svg/Google_Play_Store_badge_EN.svg') }}" alt="Get it on Google Play" loading="lazy" decoding="async">
    </a>
    <a href="{{ filled($downloadSetting->ios_url) ? $downloadSetting->ios_url : route('app.download') }}"
       target="_blank" rel="noopener noreferrer" aria-label="{{ __('tour.download.store_aria') }}">
        <img src="{{ asset('svg/Download_on_the_App_Store_Badge.svg') }}" alt="Download on the App Store" loading="lazy" decoding="async">
    </a>
</div>
<figure class="product-tour-download__qr">
    <img src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&margin=4&data={{ urlencode($qrUrl) }}"
         alt="{{ __('tour.download.qr_alt') }}" width="180" height="180" loading="lazy" decoding="async">
    <figcaption>
        <strong>{{ __('tour.download.qr_title') }}</strong>
        <span>{{ __('tour.download.qr_desc') }}</span>
    </figcaption>
</figure>
