@extends('layouts.main')

@section('title', 'EV Charge ID — Semua Kebutuhan EV dalam Satu Cockpit')
@section('description', 'Kenali fitur EV Charge ID untuk merencanakan perjalanan, mencatat charging, memahami kendaraan, dan membaca insight EV Anda.')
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
            ['@type' => 'SoftwareApplication', '@id' => $seoUrl . '#software', 'name' => 'EV Charge ID', 'applicationCategory' => 'TravelApplication', 'operatingSystem' => 'Android, iOS', 'url' => $seoUrl, 'description' => 'Aplikasi untuk membantu merencanakan perjalanan EV, mencatat sesi charging, dan memahami informasi kendaraan.'],
            ['@type' => 'FAQPage', '@id' => $seoUrl . '#faq', 'mainEntity' => $faqEntities],
        ];
    @endphp
    <script type="application/ld+json">@json(['@context' => 'https://schema.org', '@graph' => $seoGraph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)</script>
@endsection

@section('content')
    <main>
        <section id="hero" class="product-tour-hero" aria-labelledby="hero-title">
            <div class="product-tour-hero__copy" data-tour-reveal>
                <p class="product-tour-eyebrow">Proof, not promises</p>
                <h1 id="hero-title">Semua insight penting, terlihat dalam satu pandangan.</h1>
                <p class="product-tour-hero__lede">Dari perencanaan rute sampai kesehatan baterai, EV Charge ID membuat data kendaraan terasa berguna saat Anda membutuhkannya.</p>
                <a class="product-tour-button product-tour-button--primary" href="#download">Download aplikasi</a>
                <div class="product-tour-proof-list" aria-label="Fitur utama EV Charge ID">
                    <a href="#spklu-map">Peta SPKLU</a>
                    <a href="#trip-planner">Trip Planner</a>
                    <a href="#my-ev">My EV + SOH</a>
                    <a href="#faq">FAQ</a>
                </div>
            </div>
            <div class="product-tour-atlas" data-tour-reveal aria-label="Bukti tampilan aplikasi EV Charge ID">
                <figure class="product-tour-atlas__device product-tour-atlas__device--trip">
                    <picture>
                        <source srcset="{{ $productTourAssets['trip-planner']['webp'] }}" type="image/webp">
                        <img src="{{ $productTourAssets['trip-planner']['png'] }}" alt="Trip Planner EV Charge ID" width="1320" height="2868" loading="eager" decoding="async">
                    </picture>
                    <figcaption>Trip Planner</figcaption>
                </figure>
                <figure class="product-tour-atlas__device product-tour-atlas__device--session">
                    <picture>
                        <source srcset="{{ $productTourAssets['charging-session']['webp'] }}" type="image/webp">
                        <img src="{{ $productTourAssets['charging-session']['png'] }}" alt="Charging Session EV Charge ID" width="1320" height="2868" loading="eager" decoding="async">
                    </picture>
                    <figcaption>Charging Session</figcaption>
                </figure>
                <figure class="product-tour-atlas__device product-tour-atlas__device--cockpit">
                    <picture>
                        <source srcset="{{ $productTourAssets['my-ev-cockpit']['webp'] }}" type="image/webp">
                        <img src="{{ $productTourAssets['my-ev-cockpit']['png'] }}" alt="My EV cockpit dan State of Health EV Charge ID" width="1320" height="2868" loading="eager" decoding="async">
                    </picture>
                    <figcaption>My EV + SOH</figcaption>
                </figure>
            </div>
        </section>

        <section id="features" class="product-tour-overview" data-tour-reveal aria-labelledby="features-title">
            <p class="product-tour-eyebrow">Satu alur kepemilikan EV</p>
            <h2 id="features-title">Dari rencana perjalanan sampai kesehatan kendaraan.</h2>
            <div class="product-tour-overview__links">
                @foreach ($productTourFeatures as $feature)
                    <a href="#{{ $feature['id'] }}">
                        <span>{{ str_pad((string) ($loop->index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                        <strong>{{ $feature['label'] }}</strong>
                        <span aria-hidden="true">↗</span>
                    </a>
                @endforeach
                <a href="#faq">
                    <span>FAQ</span>
                    <strong>Pertanyaan umum</strong>
                    <span aria-hidden="true">↗</span>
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
                        <a href="#download" class="product-tour-text-link">Mulai dengan EV Charge ID <span aria-hidden="true">↗</span></a>
                        <a href="#features" class="product-tour-text-link product-tour-text-link--muted"><span aria-hidden="true">←</span> Daftar fitur</a>
                    </div>
                </div>
            </section>
        @endforeach

        <section id="insights" class="product-tour-support" aria-labelledby="insights-title">
            <div class="product-tour-support__media" data-tour-reveal>
                <picture>
                    <source srcset="{{ asset('images/product-tour/obd-cockpit.webp') }}" type="image/webp">
                    <img src="{{ asset('images/product-tour/obd-cockpit.png') }}" alt="OBD cockpit EV Charge ID" width="1320" height="2868" loading="lazy" decoding="async">
                </picture>
            </div>
            <div class="product-tour-support__copy" data-tour-reveal>
                <p class="product-tour-eyebrow">OBD + Vehicle Insights</p>
                <h2 id="insights-title">Telemetri kendaraan, hadir sebagai insight yang bisa dipahami.</h2>
                <p>Hubungkan data kendaraan melalui OBD untuk melihat informasi perjalanan dan kondisi kendaraan dalam cockpit EV Charge ID. Data ini membantu Anda memahami kebiasaan berkendara dan merawat kendaraan berdasarkan konteksnya.</p>
                <div class="product-tour-feature__actions">
                    <a href="#download" class="product-tour-text-link">Bawa insight ini ke perjalanan Anda <span aria-hidden="true">↗</span></a>
                    <a href="#features" class="product-tour-text-link product-tour-text-link--muted"><span aria-hidden="true">←</span> Daftar fitur</a>
                </div>
            </div>
        </section>

        <section id="faq" class="product-tour-faq" aria-labelledby="faq-title">
            <p class="product-tour-eyebrow">Pertanyaan umum</p>
            <h2 id="faq-title">Pertanyaan yang sering diajukan pengguna EV.</h2>
            <div class="product-tour-faq__grid">
                @foreach ($productTourFaqs as $faq)
                    <article>
                        <h3>{{ $faq['question'] }}</h3>
                        <p>{{ $faq['answer'] }}</p>
                    </article>
                @endforeach
            </div>
            <div class="product-tour-faq__back">
                <a href="#features" class="product-tour-text-link product-tour-text-link--muted"><span aria-hidden="true">←</span> Daftar fitur</a>
            </div>
        </section>

        <section id="download" class="product-tour-download" aria-labelledby="download-title">
            @php
                $downloadSetting = \App\Models\AppDownloadSetting::current();
                $qrUrl = rtrim(config('app.url'), '/').'/#download';
            @endphp
            <div class="product-tour-download__copy" data-tour-reveal>
                <p class="product-tour-eyebrow">Siap melihatnya sendiri?</p>
                <h2 id="download-title">Lebih siap di setiap perjalanan listrik.</h2>
                <p>Mulai dengan EV Charge ID dan jadikan data kendaraan bagian dari keputusan harian Anda.</p>
            </div>
            <div class="product-tour-download__side" data-tour-reveal>
                <div class="product-tour-download__badges" aria-label="Pilihan unduh aplikasi">
                    {{-- Badge langsung menuju store — tanpa halaman perantara.
                         Bila URL store belum diisi, fallback ke halaman pintar /download. --}}
                    <a href="{{ filled($downloadSetting->android_url) ? $downloadSetting->android_url : route('app.download') }}"
                       target="_blank" rel="noopener noreferrer" aria-label="Download EV Charge ID dari Google Play">
                        <img src="{{ asset('svg/Google_Play_Store_badge_EN.svg') }}" alt="Get it on Google Play" loading="lazy" decoding="async">
                    </a>
                    <a href="{{ filled($downloadSetting->ios_url) ? $downloadSetting->ios_url : route('app.download') }}"
                       target="_blank" rel="noopener noreferrer" aria-label="Download EV Charge ID dari App Store">
                        <img src="{{ asset('svg/Download_on_the_App_Store_Badge.svg') }}" alt="Download on the App Store" loading="lazy" decoding="async">
                    </a>
                </div>
                <figure class="product-tour-download__qr">
                    <img src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&margin=4&data={{ urlencode($qrUrl) }}"
                         alt="QR Code menuju halaman download EV Charge ID" width="180" height="180" loading="lazy" decoding="async">
                    <figcaption>
                        <strong>Scan QR Code dari ponsel Anda</strong>
                        <span>Arahkan kamera ponsel ke kode ini untuk membuka halaman download di ponsel Anda.</span>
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
