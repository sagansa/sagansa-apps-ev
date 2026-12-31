<?php

// English copy for the product-tour homepage served at /en. Structure must
// stay aligned with lang/id/tour.php — one Blade template serves both
// languages via the / and /en routes.

return [
    'meta' => [
        'title' => 'EV Charge ID — Everything Your EV Needs in One Cockpit',
        'description' => 'Explore EV Charge ID features for planning journeys, recording charging sessions, understanding your vehicle, and reading EV insights.',
    ],

    'nav' => [
        'features' => 'Features',
        'how' => 'How it works',
        'insights' => 'Insights',
        'download' => 'Download App',
        'language' => 'Language',
        'switch_aria' => 'Switch to Bahasa Indonesia',
    ],

    'seo' => [
        'app_description' => 'An app that helps you plan EV journeys, record charging sessions, and understand your vehicle.',
    ],

    'hero' => [
        'eyebrow' => 'Proof, not promises',
        'title' => 'Every insight that matters, in one view.',
        'lede' => 'From route planning to battery health, EV Charge ID makes your vehicle data useful when you need it.',
        'cta' => 'Download the app',
        'cta_aria' => 'Download the EV Charge ID app',
        'proof_aria' => 'Key features of EV Charge ID',
        'atlas_aria' => 'Screenshots proving the EV Charge ID app',
        'proof' => [
            ['anchor' => 'spklu-map', 'label' => 'SPKLU Map'],
            ['anchor' => 'trip-planner', 'label' => 'Trip Planner'],
            ['anchor' => 'my-ev', 'label' => 'My EV + SOH'],
            ['anchor' => 'faq', 'label' => 'FAQ'],
        ],
        'atlas' => [
            ['asset' => 'trip-planner', 'caption' => 'Trip Planner', 'alt' => 'Trip Planner in EV Charge ID'],
            ['asset' => 'charging-session', 'caption' => 'Charging Session', 'alt' => 'Charging Session in EV Charge ID'],
            ['asset' => 'my-ev-cockpit', 'caption' => 'My EV + SOH', 'alt' => 'My EV cockpit and State of Health in EV Charge ID'],
        ],
    ],

    'overview' => [
        'title' => 'From trip planning to battery health.',
        'description' => 'Seven capabilities that connect: from finding charging points and planning your trip, to understanding the condition of your battery.',
        'faq_label' => 'Common questions',
        'faq_summary' => 'Quick answers to the questions drivers ask most.',
    ],

    'features' => [
        [
            'id' => 'spklu-map',
            'label' => 'SPKLU Map',
            'summary' => 'An illustration of the SPKLU network reach across major Indonesian cities.',
            'title' => 'Find charging stations around you.',
            'description' => 'Browse the SPKLU map with search and filters, complete with markers showing how many charging points each area has.',
            'asset' => 'spklu-map',
            'alt' => 'SPKLU map in EV Charge ID',
        ],
        [
            'id' => 'trip-planner',
            'label' => 'Trip Planner',
            'summary' => 'Plan charging stops and energy needs before you leave.',
            'title' => 'Plan your journey before you leave.',
            'description' => 'Prepare charging stops and energy needs for your electric road trip.',
            'asset' => 'trip-planner',
            'alt' => 'Trip Planner in EV Charge ID',
        ],
        [
            'id' => 'charging-session',
            'label' => 'Charging Session',
            'summary' => 'Log the energy, duration, and cost of every session.',
            'title' => 'Keep a record of every charging session.',
            'description' => 'Log energy, duration, and cost so your charging experience stays easy to review.',
            'asset' => 'charging-session',
            'alt' => 'Charging Session in EV Charge ID',
        ],
        [
            'id' => 'charging-analytics',
            'label' => 'Charging Analytics',
            'summary' => 'Read cost and efficiency patterns from your own history.',
            'title' => 'Turn your history into insight.',
            'description' => 'See cost and efficiency patterns from the charging sessions you have recorded.',
            'asset' => 'charging-analytics',
            'alt' => 'Charging analytics in EV Charge ID',
        ],
        [
            'id' => 'my-ev',
            'label' => 'My EV + SOH',
            'summary' => 'Track vehicle, battery, and State of Health in one view.',
            'title' => 'Know your vehicle at a glance.',
            'description' => 'Monitor your vehicle, battery, and State of Health in a single view.',
            'asset' => 'my-ev-cockpit',
            'alt' => 'My EV cockpit and State of Health in EV Charge ID',
        ],
        [
            'id' => 'providers',
            'label' => 'Providers',
            'summary' => 'Compare tariffs, admin fees, and location counts.',
            'title' => 'Compare providers and tariffs.',
            'description' => 'Browse SPKLU providers with tariffs, admin fees, and location counts in one place.',
            'asset' => 'providers',
            'alt' => 'SPKLU provider list in EV Charge ID',
        ],
        [
            'id' => 'ev-market',
            'label' => 'EV Market',
            'summary' => 'Market share, sales trends, and the Indonesian EV catalogue.',
            'title' => "Read Indonesia's EV market.",
            'description' => "The EV Market tab summarizes market share, sales trends, and Indonesia's electric vehicle catalog.",
            'asset' => 'ev-market',
            'alt' => 'Indonesia EV Radar in EV Charge ID',
        ],
    ],

    'cta_feature' => 'Start with EV Charge ID',
    'back' => 'Feature list',

    'support' => [
        'eyebrow' => 'OBD + Vehicle Insights',
        'title' => 'Vehicle telemetry, delivered as insight you can act on.',
        'description' => 'Connect vehicle data through OBD to see trip and condition information in the EV Charge ID cockpit. This data helps you understand your driving habits and care for your vehicle in context.',
        'cta' => 'Bring this insight to your journeys',
        'alt' => 'Vehicle cockpit with OBD telemetry in EV Charge ID',
    ],

    // "Indonesia SPKLU Network" section — video + stylized map, decorative
    // without real SPKLU data points (spec 2026-12-31).
    'network' => [
        'eyebrow' => 'Indonesia SPKLU Network',
        'title' => 'A charging network that keeps growing across Indonesia.',
        'lede' => 'From Medan to Papua, the multi-operator SPKLU network keeps expanding. See the illustrated reach, then explore the full map with search and filters in the app.',
        'video_caption' => 'Simulated charging session at a public charging station',
        'map_caption' => 'Illustrated reach across major cities',
        'map_note' => 'Illustration of reach — explore the full map in the app.',
        'cta' => 'Explore the full map in the app',
    ],

    'faq' => [
        'eyebrow' => 'Common questions',
        'title' => 'Questions EV owners ask most.',
        // Questions follow real Google search intents of EV drivers; the
        // FAQPage JSON-LD reuses this same array.
        'items' => [
            [
                'question' => 'Where is the nearest EV charging station in Indonesia?',
                'answer' => 'EV Charge ID provides an SPKLU map with search and cluster markers that show how many charging points each area has, so you can see your options around your location or route without opening several apps at once.',
            ],
            [
                'question' => 'How much does it cost to charge at an SPKLU?',
                'answer' => 'Every provider sets its own tariff and admin fees. In the app, the provider list with tariffs is available in one place, so you can compare before you leave.',
            ],
            [
                'question' => 'Is charging an electric car cheaper than petrol?',
                'answer' => 'It depends on electricity tariffs and your driving pattern. EV Charge ID records every charging session — energy, duration, and cost — so real spending comes from your own history instead of general estimates.',
            ],
            [
                'question' => 'How do I check the battery health (SOH) of my electric car?',
                'answer' => 'State of Health (SOH) describes the battery condition compared to its original capacity. EV Charge ID reads this data through OBD2 and shows it in My EV — ideal for checking a used car before buying, verifying a new one, or keeping your own periodic records.',
            ],
            [
                'question' => 'How do I plan a long trip with an electric car?',
                'answer' => 'Long EV trips need charging points accounted for along the route. Trip Planner helps you prepare charging stops and energy needs before you depart.',
            ],
            [
                'question' => 'How do I know how efficient my electric car is?',
                'answer' => 'EV efficiency is usually expressed in km per kWh. From your recorded charging sessions, Charging Analytics shows the cost and usage efficiency patterns of your vehicle.',
            ],
            [
                'question' => "How is Indonesia's electric vehicle market growing?",
                'answer' => 'The EV Market tab summarizes market share, monthly sales trends, and the Indonesian electric vehicle catalog in one view.',
            ],
            [
                'question' => 'Which app works best as an EV companion in Indonesia?',
                'answer' => 'EV Charge ID combines an SPKLU map, charging session logging, cost analytics, battery health, and OBD insights in one app — built for electric vehicle owners in Indonesia.',
            ],
        ],
    ],

    'stats' => [
        'eyebrow' => 'Live data from the SPKLU network',
        'locations_label' => 'SPKLU Locations',
        'locations_hint' => 'Active charging points',
        'charging_label' => 'Charging Points',
        'charging_hint' => 'All connectors, every type',
        'providers_label' => 'Charging Operators',
        'providers_hint' => 'Operators connected in the app',
        'open_aria_locations' => 'Show the EV Charge ID app download link',
        'open_aria_charging' => 'Show connector type breakdown and the app download link',
        'open_aria_providers' => 'Show the provider list with their app links',
        'panel_locations_title' => 'Find them all in EV Charge ID',
        'panel_locations_copy' => 'Every point on this list can be searched, filtered, and navigated right inside the EV Charge ID app.',
        'panel_charging_title' => 'Every connector type, one app',
        'panel_charging_copy' => 'The breakdown below is computed from the same data as the in-app map.',
        'panel_providers_title' => 'Connected operators',
        'panel_providers_copy' => 'Every operator below is connected in the app — download theirs to top up and start charging.',
        'close_aria' => 'Close the stats panel',
        'types_title' => 'Connector type breakdown',
        'types_note' => 'Plug type is tracked for some sources; the rest are counted as Other.',
        'tiers_title' => 'Charging speed breakdown',
        'tiers_note' => 'Number of locations per charging speed tier.',
        'provider_app_aria' => 'Download the :name app',
        'provider_web_aria' => ':name website',
        'provider_stats_aria' => ':name — :locations locations, :chargers charging points',
    ],

    'download' => [
        'eyebrow' => 'See it for yourself?',
        'title' => 'Ready for every electric journey.',
        'copy' => 'Start with EV Charge ID and make your vehicle data part of everyday decisions.',
        'badges_aria' => 'App download options',
        'play_aria' => 'Download EV Charge ID from Google Play',
        'store_aria' => 'Download EV Charge ID from the App Store',
        'qr_title' => 'Scan the QR code with your phone',
        'qr_desc' => 'Point your phone camera at this code to open the download page on your device.',
        'qr_alt' => 'QR code linking to the EV Charge ID download page',
    ],
];
