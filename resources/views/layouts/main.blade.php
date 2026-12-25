<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    @php
        $seoTitle = trim($__env->yieldContent('title', 'EV Charger - Find Electric Vehicle Charging Stations'));
        $seoDescription = trim($__env->yieldContent('description', 'Discover and locate electric vehicle charging stations across Indonesia. Find nearby EV chargers, compare providers, and plan your electric journey with our comprehensive EV charging map.'));
        $seoBaseUrl = rtrim(config('app.url') ?: url('/'), '/');
        $seoCanonical = trim($__env->yieldContent('canonical', $seoBaseUrl . '/' . ltrim(request()->getPathInfo(), '/')));
        $seoImage = trim($__env->yieldContent('og_image', asset('images/seo/ev-charge-id-og.jpg')));
        $seoRobots = trim($__env->yieldContent('robots', 'index, follow'));
    @endphp
    <!-- SEO Meta Tags -->
    <title>{{ $seoTitle }}</title>
    <meta name="description" content="{{ $seoDescription }}">
    <meta name="keywords" content="EV charger, electric vehicle charging, Indonesia EV charging, EV charging map, electric car charging stations">
    <meta name="author" content="Sagansa EV">
    <meta name="robots" content="{{ $seoRobots }}">

    <!-- Open Graph / Facebook -->
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $seoTitle }}">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:url" content="{{ $seoCanonical }}">
    <meta property="og:image" content="{{ $seoImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:site_name" content="Sagansa EV">

    <!-- Twitter -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seoTitle }}">
    <meta name="twitter:description" content="{{ $seoDescription }}">
    <meta name="twitter:image" content="{{ $seoImage }}">

    <!-- Canonical URL -->
    <link rel="canonical" href="{{ $seoCanonical }}">

    <!-- Versi bahasa: homepage ID (/) dan EN (/en) saling ditautkan untuk SEO.
         hreflang hanya bermakna untuk halaman yang benar-benar indexable. -->
    @if (request()->path() === '/' || request()->path() === 'en')
        <link rel="alternate" hreflang="id" href="{{ $seoBaseUrl }}/">
        <link rel="alternate" hreflang="en" href="{{ $seoBaseUrl }}/en">
        <link rel="alternate" hreflang="x-default" href="{{ $seoBaseUrl }}/">
    @endif
    <meta property="og:locale" content="{{ app()->isLocale('en') ? 'en_US' : 'id_ID' }}">
    <meta property="og:locale:alternate" content="{{ app()->isLocale('en') ? 'id_ID' : 'en_US' }}">

    <!-- Favicon -->
    <link rel="icon" href="{{ asset('images/logo-files/favicon-32x32.png') }}" type="image/png">



    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @yield('additional_head')
    @livewireStyles
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.13.5/dist/cdn.min.js"></script>
    <style>
        .ev-site-nav {
            background: rgba(255, 255, 255, 0.92) !important;
            border-bottom: 1px solid rgba(15, 23, 42, 0.08);
            box-shadow: 0 18px 48px -34px rgba(15, 23, 42, 0.55);
            backdrop-filter: blur(16px);
        }

        .ev-site-nav a,
        .ev-site-nav button {
            color: #0f172a !important;
        }

        .ev-site-nav a:hover,
        .ev-site-nav button:hover,
        .ev-site-nav .nav-active {
            color: #2563eb !important;
        }

        .ev-site-nav .ev-nav-brand {
            color: #0f172a !important;
            letter-spacing: 0;
        }

        .ev-site-nav .ev-nav-logo {
            filter: drop-shadow(0 8px 16px rgba(37, 99, 235, 0.22));
        }

        .ev-site-nav .ev-dropdown-panel,
        .ev-site-nav #mobile-menu > ul {
            background: rgba(255, 255, 255, 0.98) !important;
            border: 1px solid rgba(15, 23, 42, 0.08);
            box-shadow: 0 22px 44px -28px rgba(15, 23, 42, 0.5);
            backdrop-filter: blur(16px);
        }

        .ev-site-nav .ev-dropdown-panel a:hover,
        .ev-site-nav #mobile-menu a:hover,
        .ev-site-nav #mobile-menu button:hover {
            background: #eff6ff !important;
            color: #2563eb !important;
        }
    </style>

    <!-- Google Tag Manager -->
        <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':
        new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],
        j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src=
        'https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);
        })(window,document,'script','dataLayer','GTM-NZF599BJ');</script>
        <!-- End Google Tag Manager -->

    <!-- Google tag (gtag.js) -->
    @if(config('analytics.tracking_id'))
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ config('analytics.tracking_id') }}"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', '{{ config('analytics.tracking_id') }}');
        </script>
    @endif
</head>

<body class="flex flex-col min-h-screen bg-ev-white text-ev-gray-800 @yield('body_class')">
    <nav class="ev-site-nav fixed top-0 z-50 w-full bg-opacity-90 bg-ev-blue-800">
        <div class="container px-4 mx-auto">
            <div class="flex items-center justify-between py-4">
                <a href="{{ route('home') }}" class="ev-nav-brand flex items-center text-xl font-bold text-ev-white">
                    <img src="{{ asset('images/logo-files/logo.png') }}" alt="Sagansa EV Logo" class="ev-nav-logo h-8 w-8 object-contain rounded-lg mr-2">
                    Sagansa - EV
                </a>

                <button class="lg:hidden text-ev-white" onclick="toggleMenu()">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"
                        xmlns="http://www.w3.org/2000/svg">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 6h16M4 12h16m-7 6h7"></path>
                    </svg>
                </button>

                <ul class="items-center justify-center flex-1 hidden space-x-12 lg:flex">
                    @php
                        $tourBase = app()->isLocale('en') ? route('home.en') : route('home');
                    @endphp
                    <li><a href="{{ $tourBase }}#features"
                            class="transition duration-300 text-ev-white hover:text-ev-green-400">{{ __('tour.nav.features') }}</a>
                    </li>
                    <li><a href="{{ $tourBase }}#trip-planner"
                            class="transition duration-300 text-ev-white hover:text-ev-green-400">{{ __('tour.nav.how') }}</a>
                    </li>
                    <li><a href="{{ $tourBase }}#insights"
                            class="transition duration-300 text-ev-white hover:text-ev-green-400">{{ __('tour.nav.insights') }}</a>
                    </li>
                    {{-- Link halaman marketing lama (providers/products/training/youtube/contact)
                        sengaja tidak ditampilkan: semuanya berada di balik RedirectPublicPages
                        dan hanya me-redirect balik ke homepage. --}}
                </ul>

                <ul class="items-center hidden space-x-4 lg:flex">
                    <li>
                        {{-- Pemilih bahasa manual: cookie menanam pilihan, middleware
                            deteksi menghormatinya pada kunjungan berikutnya. --}}
                        @php
                            $switchLocale = app()->isLocale('en') ? 'id' : 'en';
                        @endphp
                        <a href="{{ route('lang.switch', $switchLocale) }}"
                                class="transition duration-300 text-ev-white hover:text-ev-green-400 font-bold text-sm tracking-wide"
                                aria-label="{{ __('tour.nav.switch_aria') }}">
                            {{ strtoupper($switchLocale) }}
                        </a>
                    </li>
                    <li>
                        {{-- Buka section download di homepage, bukan modal — modal
                            menduplikasi badge yang sudah ada di section tersebut. --}}
                        <a href="{{ $tourBase }}#download"
                                class="ev-nav-download inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full bg-slate-900 border border-slate-700 hover:border-emerald-400 text-white font-bold text-xs shadow-md shadow-emerald-500/10 hover:shadow-emerald-500/25 transition-all duration-200">
                            <svg viewBox="0 0 512 512" class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg">
                                <path fill="#00D3FF" d="M32.5 17.5c-4.2 4.4-6.5 11.2-6.5 20.3v436.4c0 9.1 2.3 15.9 6.5 20.3l1.2 1.1 244.7-244.7v-5.8L33.7 16.4l-1.2 1.1z"/>
                                <path fill="#00F076" d="M359.8 322.2l-81.4-81.4v-5.8l81.4-81.4 1.8 1 96.5 54.8c27.5 15.6 27.5 41.2 0 56.9l-96.5 54.9-1.8 1z"/>
                                <path fill="#FF3A44" d="M361.6 321.2L278.4 238 32.5 483.9c9.1 9.6 24 10.7 41.1 1.1l288-163.8z"/>
                                <path fill="#FFC400" d="M361.6 190.8L73.6 27c-17.1-9.6-32-8.5-41.1 1.1L278.4 274l83.2-83.2z"/>
                            </svg>
                            <span>Download App</span>
                        </a>
                    </li>
                    @auth                        <li><a href="{{ route('filament.admin.auth.login') }}"
                                class="transition duration-300 text-ev-white hover:text-ev-green-400 {{ request()->routeIs('filament.admin.auth.login') ? 'font-bold text-ev-green-400' : '' }}">Apps</a>
                        </li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit"
                                    class="transition duration-300 text-ev-white hover:text-ev-green-400">Logout</button>
                            </form>
                        </li>
                    @endauth
                </ul>
            </div>
        </div>
        <div id="mobile-menu" class="hidden lg:hidden">
            <ul class="py-2 bg-ev-blue-800">
                <li><a href="{{ $tourBase }}#features"
                        class="block px-4 py-2 text-ev-white hover:bg-ev-blue-700">{{ __('tour.nav.features') }}</a>
                </li>
                <li><a href="{{ $tourBase }}#trip-planner"
                        class="block px-4 py-2 text-ev-white hover:bg-ev-blue-700">{{ __('tour.nav.how') }}</a>
                </li>
                <li><a href="{{ $tourBase }}#insights"
                        class="block px-4 py-2 text-ev-white hover:bg-ev-blue-700">{{ __('tour.nav.insights') }}</a>
                </li>
                {{-- <li class="relative">
                    <button onclick="toggleMobileDropdown()"
                        class="flex items-center justify-between w-full px-4 py-2 text-ev-white hover:bg-ev-blue-700 {{ request()->routeIs(['chargers', 'pln-chargers']) ? 'font-bold bg-ev-blue-700 text-ev-green-400' : '' }}">
                        Chargers
                        <svg class="w-4 h-4 ml-1 transition-transform duration-200 transform" id="mobile-arrow"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24"
                            xmlns="http://www.w3.org/2000/svg">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7">
                            </path>
                        </svg>
                    </button>
                    <div id="mobile-dropdown" class="hidden px-4 bg-ev-blue-900">
                        <a href="{{ route('pln-chargers') }}"
                            class="block px-4 py-2 text-ev-white hover:bg-ev-blue-700 {{ request()->routeIs('pln-chargers') ? 'font-bold bg-ev-blue-700 text-ev-green-400' : '' }}">
                            PLN Chargers
                        </a>
                        <a href="{{ route('chargers') }}"
                            class="block px-4 py-2 text-ev-white hover:bg-ev-blue-700 {{ request()->routeIs('chargers') ? 'font-bold bg-ev-blue-700 text-ev-green-400' : '' }}">
                            Community Chargers
                        </a>
                    </div>
                </li> --}}
                {{-- Link halaman marketing lama (providers/products/training/youtube/contact)
                    sengaja tidak ditampilkan: semuanya berada di balik RedirectPublicPages
                    dan hanya me-redirect balik ke homepage. --}}

                {{-- Pemilih bahasa manual (mobile) --}}
                @php
                    $switchLocaleMobile = app()->isLocale('en') ? 'id' : 'en';
                @endphp
                <li><a href="{{ route('lang.switch', $switchLocaleMobile) }}"
                        class="block px-4 py-2 text-ev-white hover:bg-ev-blue-700 font-bold"
                        aria-label="{{ __('tour.nav.switch_aria') }}">{{ __('tour.nav.language') }}: {{ strtoupper($switchLocaleMobile) }}</a>
                </li>

                <li>
                    {{-- Anchor ke section download homepage, bukan modal — hindari
                        duplikasi badge yang sudah ditampilkan di section itu. --}}
                    <a href="{{ $tourBase }}#download"
                            class="ev-nav-download flex items-center justify-between w-full px-4 py-2.5 font-bold text-emerald-400 bg-slate-900 hover:bg-slate-800 border-y border-slate-700">
                        <span class="flex items-center gap-2">
                            <svg viewBox="0 0 512 512" class="w-4 h-4" xmlns="http://www.w3.org/2000/svg">
                                <path fill="#00D3FF" d="M32.5 17.5c-4.2 4.4-6.5 11.2-6.5 20.3v436.4c0 9.1 2.3 15.9 6.5 20.3l1.2 1.1 244.7-244.7v-5.8L33.7 16.4l-1.2 1.1z"/>
                                <path fill="#00F076" d="M359.8 322.2l-81.4-81.4v-5.8l81.4-81.4 1.8 1 96.5 54.8c27.5 15.6 27.5 41.2 0 56.9l-96.5 54.9-1.8 1z"/>
                                <path fill="#FF3A44" d="M361.6 321.2L278.4 238 32.5 483.9c9.1 9.6 24 10.7 41.1 1.1l288-163.8z"/>
                                <path fill="#FFC400" d="M361.6 190.8L73.6 27c-17.1-9.6-32-8.5-41.1 1.1L278.4 274l83.2-83.2z"/>
                            </svg>
                            Download Mobile App
                        </span>
                        <span class="text-[10px] bg-emerald-500/20 text-emerald-300 px-2 py-0.5 rounded border border-emerald-500/30">Baru</span>
                    </a>
                </li>

                <!-- Garis pemisah -->
                <li class="my-2 border-t border-ev-blue-700"></li>

                @auth
                    <li><a href="{{ route('filament.admin.auth.login') }}"
                            class="block px-4 py-2 text-ev-white hover:bg-ev-blue-700 {{ request()->routeIs('filament.admin.auth.login') ? 'font-bold bg-ev-blue-700 text-ev-green-400' : '' }}">Apps</a>
                    </li>
                    <li>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                class="block w-full px-4 py-2 text-left text-ev-white hover:bg-ev-blue-700">Logout</button>
                        </form>
                    </li>
                @endauth
            </ul>
        </div>
    </nav>

    @php
        $contentClasses = trim($__env->yieldContent('content_classes', 'flex-grow pt-16 md:pt-16'));
    @endphp

    <div class="{{ $contentClasses }}">
        @yield('content')
    </div>

    @stack('scripts')

    <script>
        function toggleMenu() {
            const mobileMenu = document.getElementById('mobile-menu');
            mobileMenu.classList.toggle('hidden');
        }

        // Dropdown desktop/mobile (desktop-dropdown, mobile-dropdown) sudah tidak
        // ada di markup — handler click-outside yang merujuknya dihapus agar
        // tidak melempar TypeError di setiap klik.
    </script>
    <x-app-download-modal />
</body>

</html>
