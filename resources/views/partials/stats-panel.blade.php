{{-- Isi modal stat rail — TIGA blok, satu terlihat saat modal dibuka.
     Dirender SSR, interaksi hanya menyembunyikan/menampilkan (tanpa fetch).
     h3 ber-id dipakai dialog sebagai aria-labelledby dinamis (lihat JS). --}}
<div data-stats-panel="locations" hidden>
    <div class="product-tour-stats__panelcopy">
        <h3 id="stats-modal-title">{{ __('tour.stats.panel_locations_title') }}</h3>
        <p>{{ __('tour.stats.panel_locations_copy') }}</p>
    </div>
    @include('partials.app-download-badges')
</div>

<div data-stats-panel="charging" hidden>
    <div class="product-tour-stats__panelcopy">
        <h3 id="stats-modal-title-charging">{{ __('tour.stats.panel_charging_title') }}</h3>
        <p>{{ __('tour.stats.panel_charging_copy') }}</p>
    </div>
    <div class="product-tour-stats__tables">
        <section>
            <h4>{{ __('tour.stats.types_title') }}</h4>
            <dl class="product-tour-stats__table">
                @foreach ($publicStats['charging_types'] as $type)
                    <div>
                        <dt>{{ $type['label'] }}</dt>
                        <dd>{{ $formatAngka($type['count']) }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="product-tour-stats__note">{{ __('tour.stats.types_note') }}</p>
        </section>
        <section>
            <h4>{{ __('tour.stats.tiers_title') }}</h4>
            <dl class="product-tour-stats__table">
                @foreach ($publicStats['charging_tiers'] as $tier)
                    <div>
                        <dt>{{ $tier['label'] }}</dt>
                        <dd>{{ $formatAngka($tier['count']) }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="product-tour-stats__note">{{ __('tour.stats.tiers_note') }}</p>
        </section>
    </div>
    @include('partials.app-download-badges')
</div>

<div data-stats-panel="providers" hidden>
    <div class="product-tour-stats__panelcopy">
        <h3 id="stats-modal-title-providers">{{ __('tour.stats.panel_providers_title') }}</h3>
        <p>{{ __('tour.stats.panel_providers_copy') }}</p>
    </div>
    <ul class="product-tour-stats__providers">
        @foreach ($publicStats['providers'] as $provider)
            <li>
                <img src="{{ $provider['logo'] }}" alt="" loading="lazy" decoding="async"
                     onerror="this.onerror=null;this.src='{{ asset('images/ev-charging.png') }}';">
                <div class="product-tour-stats__providermeta">
                    <strong>{{ $provider['name'] }}</strong>
                    <span aria-label="{{ __('tour.stats.provider_stats_aria', ['name' => $provider['name'], 'locations' => $provider['location_count'], 'chargers' => $provider['charger_count']]) }}">
                        {{ $formatAngka($provider['location_count']) }} {{ __('tour.stats.locations_label') }} · {{ $formatAngka($provider['charger_count']) }} {{ __('tour.stats.charging_label') }}
                    </span>
                </div>
                <div class="product-tour-stats__providerlinks">
                    @if ($provider['google'])
                        <a href="{{ $provider['google'] }}" target="_blank" rel="noopener noreferrer"
                           aria-label="{{ __('tour.stats.provider_app_aria', ['name' => $provider['name']]) }}">
                            <img src="{{ asset('svg/Google_Play_Store_badge_EN.svg') }}" alt="Google Play" loading="lazy" decoding="async">
                        </a>
                    @endif
                    @if ($provider['ios'])
                        <a href="{{ $provider['ios'] }}" target="_blank" rel="noopener noreferrer"
                           aria-label="{{ __('tour.stats.provider_app_aria', ['name' => $provider['name']]) }}">
                            <img src="{{ asset('svg/Download_on_the_App_Store_Badge.svg') }}" alt="App Store" loading="lazy" decoding="async">
                        </a>
                    @endif
                    @if ($provider['web'])
                        <a href="{{ $provider['web'] }}" target="_blank" rel="noopener noreferrer"
                           aria-label="{{ __('tour.stats.provider_web_aria', ['name' => $provider['name']]) }}">
                            <img src="{{ asset('svg/website-ui-web-svgrepo-com.svg') }}" alt="Web" loading="lazy" decoding="async">
                        </a>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
</div>
