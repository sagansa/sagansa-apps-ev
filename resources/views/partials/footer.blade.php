{{-- Footer publik bersama: identitas brand, kontak WhatsApp, dan legal (copyright
    + tautan kebijakan). Dipasang di layouts/main sehingga tampil di semua halaman
    dengan layout tersebut. Permukaan gelap senada dengan section cockpit homepage.

    Nomor WA mengikuti pola app-download.blade.php: sumbernya setting
    whatsapp_number (fallback 08111923572), dinormalisasi ke format internasional
    untuk tautan wa.me. --}}
@php
    $footerSetting = \App\Models\AppDownloadSetting::current();
    $rawWa = $footerSetting?->whatsapp_number ?? '08111923572';
    $digitsWa = preg_replace('/[^0-9]/', '', $rawWa);
    $cleanWa = str_starts_with($digitsWa, '0') ? ('62' . substr($digitsWa, 1)) : $digitsWa;
    $waText = urlencode($footerSetting?->whatsapp_text ?? 'Halo Admin EV Charge ID, saya ingin bertanya mengenai kerjasama / bantuan aplikasi.');
    $waUrl = 'https://wa.me/' . $cleanWa . '?text=' . $waText;
    // Kebijakan privasi punya versi EN terpisah (/en/privacy); Terms hanya
    // tersedia dalam satu versi (/terms).
    $privacyUrl = app()->isLocale('en') ? route('privacy.en') : route('privacy.short');
@endphp

<footer class="bg-[#0f172a] text-[#f4f8fa]" aria-label="{{ __('footer.brand_name') }}">
    <div class="container mx-auto px-4 py-12 md:py-14">
        <div class="grid gap-10 md:grid-cols-12">

            {{-- Brand + tagline --}}
            <div class="md:col-span-6">
                <div class="flex items-center gap-3">
                    <img src="{{ asset('images/logo-files/logo.png') }}"
                         alt="{{ __('footer.brand_name') }}"
                         class="h-10 w-10 rounded-lg object-contain">
                    <span class="text-lg font-bold">{{ __('footer.brand_name') }}</span>
                </div>
                <p class="mt-4 max-w-md text-sm leading-relaxed text-[#94a3b8]">
                    {{ __('footer.tagline') }}
                </p>
            </div>

            {{-- Kontak WhatsApp --}}
            <div class="md:col-span-3">
                <h2 class="text-sm font-semibold tracking-wide text-white">{{ __('footer.contact_heading') }}</h2>
                <p class="mt-3 text-sm leading-relaxed text-[#94a3b8]">{{ __('footer.contact_copy') }}</p>
                <a href="{{ $waUrl }}" target="_blank" rel="noopener noreferrer"
                   class="mt-4 inline-flex items-center gap-2.5 rounded-full bg-[#10b981] px-4 py-2.5 text-sm font-semibold text-[#042F2E] transition-colors duration-200 hover:bg-[#059669]"
                   aria-label="{{ __('footer.wa_aria') }}">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="currentColor" aria-hidden="true">
                        <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
                    </svg>
                    <span>{{ __('footer.wa_display') }}</span>
                </a>
            </div>

            {{-- Legal --}}
            <div class="md:col-span-3">
                <h2 class="text-sm font-semibold tracking-wide text-white">{{ __('footer.legal_heading') }}</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    <li><a href="{{ $privacyUrl }}" class="text-[#94a3b8] transition-colors duration-200 hover:text-emerald-400">Kebijakan Privasi / Privacy Policy</a></li>
                    <li><a href="{{ route('terms.short') }}" class="text-[#94a3b8] transition-colors duration-200 hover:text-emerald-400">Syarat & Ketentuan / Terms of Service</a></li>
                </ul>
            </div>
        </div>

        {{-- Bar copyright --}}
        <div class="mt-10 border-t border-white/10 pt-6">
            <p class="text-sm text-[#94a3b8]">
                © {{ date('Y') }} {{ __('footer.copyright_holder') }}. {{ __('footer.copyright_rights') }}
            </p>
        </div>
    </div>
</footer>
