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
            <div class="product-tour-stats" data-tour-reveal>
                @php
                    $formatAngka = fn (int $value) => number_format($value, 0, ',', app()->getLocale() === 'id' ? '.' : ',');
                @endphp
                <ul class="product-tour-stats__list" aria-label="{{ __('tour.stats.eyebrow') }}">
                    <li>
                        <button type="button" class="product-tour-stats__trigger" data-stats-trigger="locations"
                                aria-haspopup="dialog" aria-controls="stats-modal"
                                aria-label="{{ __('tour.stats.open_aria_locations') }}">
                            <span class="product-tour-stats__value">{{ $formatAngka($publicStats['locations']) }}</span>
                            <span class="product-tour-stats__label">{{ __('tour.stats.locations_label') }}</span>
                            <span class="product-tour-stats__hint">{{ __('tour.stats.locations_hint') }}</span>
                        </button>
                    </li>
                    <li>
                        <button type="button" class="product-tour-stats__trigger" data-stats-trigger="charging"
                                aria-haspopup="dialog" aria-controls="stats-modal"
                                aria-label="{{ __('tour.stats.open_aria_charging') }}">
                            <span class="product-tour-stats__value">{{ $formatAngka($publicStats['charging']) }}</span>
                            <span class="product-tour-stats__label">{{ __('tour.stats.charging_label') }}</span>
                            <span class="product-tour-stats__hint">{{ __('tour.stats.charging_hint') }}</span>
                        </button>
                    </li>
                    <li>
                        <button type="button" class="product-tour-stats__trigger" data-stats-trigger="providers"
                                aria-haspopup="dialog" aria-controls="stats-modal"
                                aria-label="{{ __('tour.stats.open_aria_providers') }}">
                            <span class="product-tour-stats__value">{{ $formatAngka($publicStats['provider_count']) }}</span>
                            <span class="product-tour-stats__label">{{ __('tour.stats.providers_label') }}</span>
                            <span class="product-tour-stats__hint">{{ __('tour.stats.providers_hint') }}</span>
                        </button>
                    </li>
                </ul>
            </div>
            <div class="product-tour-hero__grid">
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

        {{-- Section dedicated "Jaringan SPKLU Indonesia" — video + peta stylized
             dekoratif tanpa titik data SPKLU (spec 2026-12-31). Anchor id="spklu-map"
             dipertahankan; entri spklu-map pada loop fitur di-skip agar tak dobel. --}}
        <section id="spklu-map" class="product-tour-network" aria-labelledby="spklu-map-title">
            <div class="product-tour-network__header" data-tour-reveal>
                <p class="product-tour-eyebrow">{{ __('tour.network.eyebrow') }}</p>
                <h2 id="spklu-map-title">{{ __('tour.network.title') }}</h2>
                <p>{{ __('tour.network.lede') }}</p>
                <a href="#download" class="product-tour-text-link">{{ __('tour.network.cta') }} <span aria-hidden="true">↗</span></a>
            </div>
            <div class="product-tour-network__grid">
                <figure class="product-tour-network__video-wrap" data-tour-reveal>
                    <video class="product-tour-network__video" autoplay muted loop playsinline preload="metadata"
                           poster="{{ asset('videos/spklu-network-tour-poster.jpg') }}"
                           aria-label="{{ __('tour.network.video_caption') }}">
                        <source src="{{ asset('videos/spklu-network-tour.mp4') }}" type="video/mp4">
                    </video>
                    <figcaption>{{ __('tour.network.video_caption') }}</figcaption>
                </figure>
                <figure class="product-tour-network__map-wrap" data-tour-reveal>
                    <div class="product-tour-network__map-panel">
                        @include('partials.indonesia-map')
                    </div>
                    <figcaption>
                        {{ __('tour.network.map_caption') }}
                        <span class="product-tour-network__note">{{ __('tour.network.map_note') }}</span>
                    </figcaption>
                </figure>
            </div>
        </section>

        @foreach ($productTourFeatures as $index => $feature)
            @if ($feature['id'] === 'spklu-map')
                @continue
            @endif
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
            <div class="product-tour-download__copy" data-tour-reveal>
                <p class="product-tour-eyebrow">{{ __('tour.download.eyebrow') }}</p>
                <h2 id="download-title">{{ __('tour.download.title') }}</h2>
                <p>{{ __('tour.download.copy') }}</p>
            </div>
            <div class="product-tour-download__side" data-tour-reveal>
                @include('partials.app-download-badges')
            </div>
        </section>

        {{-- Modal detail stat rail: lokasi/charging → download aplikasi,
             provider → daftar operator. Konten SSR, JS hanya menampilkan satu
             blok dan mengelola fokus (spec 2026-12-26, revisi modal). --}}
        <div class="product-tour-modal" id="stats-modal" hidden>
            <div class="product-tour-modal__backdrop" data-stats-close></div>
            <div class="product-tour-modal__card" role="dialog" aria-modal="true" aria-labelledby="stats-modal-title">
                <button type="button" class="product-tour-modal__close" data-stats-close
                        aria-label="{{ __('tour.stats.close_aria') }}">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor"
                         stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                        <path d="M6 6l12 12M18 6L6 18"/>
                    </svg>
                </button>
                @include('partials.stats-panel')
            </div>
        </div>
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

        (() => {
            const triggers = document.querySelectorAll('[data-stats-trigger]');
            const modal = document.getElementById('stats-modal');
            if (!triggers.length || !modal) {
                return;
            }
            const card = modal.querySelector('.product-tour-modal__card');
            const blocks = modal.querySelectorAll('[data-stats-panel]');
            const closers = modal.querySelectorAll('[data-stats-close]');
            const closeButton = modal.querySelector('.product-tour-modal__close');
            const TRANSITION_MS = 180;
            let lastTrigger = null;

            const open = (mode, trigger) => {
                const target = modal.querySelector(`[data-stats-panel="${mode}"]`);
                if (!target) {
                    return;
                }
                blocks.forEach((block) => { block.hidden = block !== target; });
                const title = target.querySelector('h3');
                if (title && title.id && card) {
                    card.setAttribute('aria-labelledby', title.id);
                }
                lastTrigger = trigger || null;
                modal.hidden = false;
                document.documentElement.classList.add('stats-modal-locked');
                window.requestAnimationFrame(() => modal.classList.add('is-open'));
                if (closeButton) {
                    closeButton.focus();
                }
            };

            const close = () => {
                if (modal.hidden) {
                    return;
                }
                modal.classList.remove('is-open');
                document.documentElement.classList.remove('stats-modal-locked');
                window.setTimeout(() => { modal.hidden = true; }, TRANSITION_MS);
                if (lastTrigger) {
                    lastTrigger.focus();
                }
                lastTrigger = null;
            };

            triggers.forEach((trigger) => {
                trigger.addEventListener('click', () => open(trigger.dataset.statsTrigger, trigger));
            });
            closers.forEach((element) => element.addEventListener('click', close));
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape') {
                    close();
                }
            });
        })();

        // Reduced-motion: video jaringan SPKLU tidak autoplay — poster + kontrol
        // manual (spec 2026-12-31).
        (() => {
            if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return;
            }
            document.querySelectorAll('.product-tour-network__video').forEach((video) => {
                video.removeAttribute('autoplay');
                video.removeAttribute('loop');
                video.controls = true;
            });
        })();
    </script>
@endpush
