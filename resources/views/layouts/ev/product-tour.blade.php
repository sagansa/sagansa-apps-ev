@extends('layouts.main')

@section('title', __('tour.meta.title'))
@section('description', __('tour.meta.description'))
@section('og_image', asset('images/seo/ev-charge-id-og.jpg'))
@section('body_class', 'product-tour-page')
@section('content_classes', 'flex-grow pt-16 md:pt-16')

@section('additional_head')
    @php
        $seoUrl = rtrim(config('app.url') ?: url('/'), '/') . '/';
        $faqEntities = collect($productTourFaqs)->map(fn (array $faq) => [
            '@type' => 'Question',
            'name' => $faq['question'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']],
        ])->values()->all();
        $seoGraph = [
            ['@type' => 'Organization', '@id' => $seoUrl . '#organization', 'name' => 'Sagansa EV', 'url' => $seoUrl, 'logo' => asset('images/logo-files/logo.png')],
            ['@type' => 'WebSite', '@id' => $seoUrl . '#website', 'url' => $seoUrl, 'name' => 'EV Charge ID', 'publisher' => ['@id' => $seoUrl . '#organization']],
            ['@type' => 'SoftwareApplication', '@id' => $seoUrl . '#software', 'name' => 'EV Charge ID', 'applicationCategory' => 'TravelApplication', 'operatingSystem' => 'Android, iOS', 'url' => $seoUrl, 'description' => __('tour.seo.app_description')],
            ['@type' => 'FAQPage', '@id' => $seoUrl . '#faq', 'mainEntity' => $faqEntities],
        ];
    @endphp
    <script type="application/ld+json">@json(['@context' => 'https://schema.org', '@graph' => $seoGraph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)</script>
@endsection

@section('content')
    <main>
        <section id="hero" class="product-tour-hero" aria-labelledby="hero-title">
            <div class="product-tour-hero__copy" data-tour-reveal>
                <p class="product-tour-eyebrow">{{ __('tour.hero.eyebrow') }}</p>
                <h1 id="hero-title">{{ __('tour.hero.title') }}</h1>
                <p class="product-tour-hero__lede">{{ __('tour.hero.lede') }}</p>
                <a class="product-tour-button product-tour-button--primary" href="#download">{{ __('tour.hero.cta') }}</a>
                <div class="product-tour-proof-list" aria-label="{{ __('tour.hero.proof_aria') }}">
                    @foreach (__('tour.hero.proof') as $proof)
                        <a href="#{{ $proof['anchor'] }}">{{ $proof['label'] }}</a>
                    @endforeach
                </div>
            </div>
            <div class="product-tour-atlas" data-tour-reveal aria-label="{{ __('tour.hero.atlas_aria') }}">
                @foreach (__('tour.hero.atlas') as $device)
                    <figure class="product-tour-atlas__device product-tour-atlas__device--{{ $loop->iteration === 1 ? 'trip' : ($loop->iteration === 2 ? 'session' : 'cockpit') }}">
                        <picture>
                            <source srcset="{{ $productTourAssets[$device['asset']]['webp'] }}" type="image/webp">
                            <img src="{{ $productTourAssets[$device['asset']]['png'] }}" alt="{{ $device['alt'] }}" width="1320" height="2868" loading="eager" decoding="async">
                        </picture>
                        <figcaption>{{ $device['caption'] }}</figcaption>
                    </figure>
                @endforeach
            </div>
        </section>

        <section id="features" class="product-tour-overview" data-tour-reveal aria-labelledby="features-title">
            <h2 id="features-title">{{ __('tour.overview.title') }}</h2>
            <p class="product-tour-overview__lede">{{ __('tour.overview.description') }}</p>
            <div class="product-tour-overview__links">
                @foreach ($productTourFeatures as $feature)
                    <a href="#{{ $feature['id'] }}">
                        <strong>{{ $feature['label'] }}</strong>
                        <span class="product-tour-overview__summary">{{ $feature['summary'] }}</span>
                        <span class="product-tour-overview__arrow" aria-hidden="true">↗</span>
                    </a>
                @endforeach
                <a href="#faq">
                    <strong>{{ __('tour.overview.faq_label') }}</strong>
                    <span class="product-tour-overview__summary">{{ __('tour.overview.faq_summary') }}</span>
                    <span class="product-tour-overview__arrow" aria-hidden="true">↗</span>
                </a>
            </div>
        </section>

        @foreach ($productTourFeatures as $index => $feature)
            <section id="{{ $feature['id'] }}" class="product-tour-feature {{ $index % 2 ? 'product-tour-feature--reverse' : '' }}" aria-labelledby="{{ $feature['id'] }}-title">
                <div class="product-tour-feature__media" data-tour-reveal>
                    <picture>
                        <source srcset="{{ $productTourAssets[$feature['asset']]['webp'] }}" type="image/webp">
                        <img src="{{ $productTourAssets[$feature['asset']]['png'] }}" alt="{{ $feature['alt'] }}" width="1320" height="2868" loading="lazy" decoding="async">
                    </picture>
                </div>
                <div class="product-tour-feature__copy" data-tour-reveal>
                    <p class="product-tour-eyebrow">{{ $feature['label'] }}</p>
                    <h2 id="{{ $feature['id'] }}-title">{{ $feature['title'] }}</h2>
                    <p>{{ $feature['description'] }}</p>
                    <div class="product-tour-feature__actions">
                        <a href="#download" class="product-tour-text-link">{{ __('tour.cta_feature') }} <span aria-hidden="true">↗</span></a>
                        <a href="#features" class="product-tour-text-link product-tour-text-link--muted"><span aria-hidden="true">←</span> {{ __('tour.back') }}</a>
                    </div>
                </div>
            </section>
        @endforeach

        <section id="insights" class="product-tour-support" aria-labelledby="insights-title">
            <div class="product-tour-support__media" data-tour-reveal>
                <picture>
                    <source srcset="{{ $productTourAssets['my-ev-cockpit']['webp'] }}" type="image/webp">
                    <img src="{{ $productTourAssets['my-ev-cockpit']['png'] }}" alt="{{ __('tour.support.alt') }}" width="1320" height="2868" loading="lazy" decoding="async">
                </picture>
            </div>
            <div class="product-tour-support__copy" data-tour-reveal>
                <p class="product-tour-eyebrow">{{ __('tour.support.eyebrow') }}</p>
                <h2 id="insights-title">{{ __('tour.support.title') }}</h2>
                <p>{{ __('tour.support.description') }}</p>
                <div class="product-tour-feature__actions">
                    <a href="#download" class="product-tour-text-link">{{ __('tour.support.cta') }} <span aria-hidden="true">↗</span></a>
                    <a href="#features" class="product-tour-text-link product-tour-text-link--muted"><span aria-hidden="true">←</span> {{ __('tour.back') }}</a>
                </div>
            </div>
        </section>

        <section id="faq" class="product-tour-faq" aria-labelledby="faq-title">
            <p class="product-tour-eyebrow">{{ __('tour.faq.eyebrow') }}</p>
            <h2 id="faq-title">{{ __('tour.faq.title') }}</h2>
            <div class="product-tour-faq__grid">
                @foreach ($productTourFaqs as $faq)
                    <article>
                        <h3>{{ $faq['question'] }}</h3>
                        <p>{{ $faq['answer'] }}</p>
                    </article>
                @endforeach
            </div>
            <div class="product-tour-faq__back">
                <a href="#features" class="product-tour-text-link product-tour-text-link--muted"><span aria-hidden="true">←</span> {{ __('tour.back') }}</a>
            </div>
        </section>

        <section id="download" class="product-tour-download" aria-labelledby="download-title">
            @php
                $downloadSetting = \App\Models\AppDownloadSetting::current();
                $qrUrl = rtrim(config('app.url'), '/').'/#download';
            @endphp
            <div class="product-tour-download__copy" data-tour-reveal>
                <p class="product-tour-eyebrow">{{ __('tour.download.eyebrow') }}</p>
                <h2 id="download-title">{{ __('tour.download.title') }}</h2>
                <p>{{ __('tour.download.copy') }}</p>
            </div>
            <div class="product-tour-download__side" data-tour-reveal>
                <div class="product-tour-download__badges" aria-label="{{ __('tour.download.badges_aria') }}">
                    {{-- Badge langsung menuju store — tanpa halaman perantara.
                         Bila URL store belum diisi, fallback ke halaman pintar /download. --}}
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
            </div>
        </section>
    </main>
@endsection

@push('scripts')
    <script>
        (() => {
            if (!('IntersectionObserver' in window)) {
                return;
            }

            document.documentElement.classList.add('js');

            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (!entry.isIntersecting) {
                        return;
                    }

                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                });
            }, { threshold: 0.12, rootMargin: '0px 0px -8% 0px' });

            document.querySelectorAll('[data-tour-reveal]').forEach((element) => observer.observe(element));
        })();
    </script>
@endpush
