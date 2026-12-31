<?php

// Copy homepage product-tour versi Bahasa Indonesia. Struktur file ini harus
// tetap sejajar dengan lang/en/tour.php — satu template Blade (layouts.ev
// .product-tour) melayani kedua bahasa lewat route / dan /en.

return [
    'meta' => [
        'title' => 'EV Charge ID — Semua Kebutuhan EV dalam Satu Cockpit',
        'description' => 'Kenali fitur EV Charge ID untuk merencanakan perjalanan, mencatat charging, memahami kendaraan, dan membaca insight EV Anda.',
    ],

    'nav' => [
        'features' => 'Fitur',
        'how' => 'Cara kerja',
        'insights' => 'Insights',
        'download' => 'Download App',
        'language' => 'Bahasa',
        'switch_aria' => 'Ganti ke Bahasa Inggris',
    ],

    'seo' => [
        'app_description' => 'Aplikasi untuk membantu merencanakan perjalanan EV, mencatat sesi charging, dan memahami informasi kendaraan.',
    ],

    'hero' => [
        'eyebrow' => 'Proof, not promises',
        'title' => 'Semua insight penting, terlihat dalam satu pandangan.',
        'lede' => 'Dari perencanaan rute sampai kesehatan baterai, EV Charge ID membuat data kendaraan terasa berguna saat Anda membutuhkannya.',
        'cta' => 'Download aplikasi',
        'cta_aria' => 'Download aplikasi EV Charge ID',
        'proof_aria' => 'Fitur utama EV Charge ID',
        'atlas_aria' => 'Bukti tampilan aplikasi EV Charge ID',
        'proof' => [
            ['anchor' => 'spklu-map', 'label' => 'Peta SPKLU'],
            ['anchor' => 'trip-planner', 'label' => 'Trip Planner'],
            ['anchor' => 'my-ev', 'label' => 'My EV + SOH'],
            ['anchor' => 'faq', 'label' => 'FAQ'],
        ],
        'atlas' => [
            ['asset' => 'trip-planner', 'caption' => 'Trip Planner', 'alt' => 'Trip Planner EV Charge ID'],
            ['asset' => 'charging-session', 'caption' => 'Charging Session', 'alt' => 'Charging Session EV Charge ID'],
            ['asset' => 'my-ev-cockpit', 'caption' => 'My EV + SOH', 'alt' => 'My EV cockpit dan State of Health EV Charge ID'],
        ],
    ],

    'overview' => [
        'title' => 'Dari rencana perjalanan sampai kesehatan kendaraan.',
        'description' => 'Tujuh kemampuan yang saling menyambung: dari mencari titik isi dan merencanakan perjalanan, sampai memahami kondisi baterai kendaraan Anda.',
        'faq_label' => 'Pertanyaan umum',
        'faq_summary' => 'Jawaban singkat untuk pertanyaan yang paling sering muncul.',
    ],

    'features' => [
        [
            'id' => 'spklu-map',
            'label' => 'Peta SPKLU',
            'summary' => 'Ilustrasi jangkauan jaringan SPKLU di kota-kota besar Indonesia.',
            'title' => 'Temukan titik SPKLU di sekitar Anda.',
            'description' => 'Jelajahi peta SPKLU dengan pencarian dan filter, lengkap dengan penanda jumlah titik di tiap area.',
            'asset' => 'spklu-map',
            'alt' => 'Peta SPKLU EV Charge ID',
        ],
        [
            'id' => 'trip-planner',
            'label' => 'Trip Planner',
            'summary' => 'Susun charging stop dan kebutuhan energi sebelum berangkat.',
            'title' => 'Rencanakan perjalanan sebelum berangkat.',
            'description' => 'Siapkan charging stop dan kebutuhan energi untuk perjalanan listrik Anda.',
            'asset' => 'trip-planner',
            'alt' => 'Trip Planner EV Charge ID',
        ],
        [
            'id' => 'charging-session',
            'label' => 'Charging Session',
            'summary' => 'Catat energi, durasi, dan biaya setiap sesi charging.',
            'title' => 'Simpan setiap sesi charging.',
            'description' => 'Catat energi, durasi, dan biaya agar pengalaman charging mudah dipahami kembali.',
            'asset' => 'charging-session',
            'alt' => 'Charging Session EV Charge ID',
        ],
        [
            'id' => 'charging-analytics',
            'label' => 'Charging Analytics',
            'summary' => 'Baca pola biaya dan efisiensi dari riwayat sesi Anda.',
            'title' => 'Ubah riwayat menjadi insight.',
            'description' => 'Lihat pola biaya dan efisiensi dari sesi charging yang sudah tersimpan.',
            'asset' => 'charging-analytics',
            'alt' => 'Charging analytics EV Charge ID',
        ],
        [
            'id' => 'my-ev',
            'label' => 'My EV + SOH',
            'summary' => 'Pantau kendaraan, baterai, dan State of Health dalam satu tampilan.',
            'title' => 'Kenali kendaraan dari cockpit-nya.',
            'description' => 'Pantau kendaraan, baterai, dan State of Health dalam satu tampilan.',
            'asset' => 'my-ev-cockpit',
            'alt' => 'My EV cockpit dan State of Health EV Charge ID',
        ],
        [
            'id' => 'providers',
            'label' => 'Provider',
            'summary' => 'Bandingkan tarif, biaya admin, dan jumlah lokasi tiap provider.',
            'title' => 'Bandingkan provider dan tarifnya.',
            'description' => 'Lihat daftar provider SPKLU beserta tarif, biaya admin, dan jumlah lokasinya dalam satu tempat.',
            'asset' => 'providers',
            'alt' => 'Daftar provider SPKLU EV Charge ID',
        ],
        [
            'id' => 'ev-market',
            'label' => 'EV Market',
            'summary' => 'Pangsa pasar, tren penjualan, dan katalog kendaraan listrik Indonesia.',
            'title' => 'Baca pasar EV Indonesia.',
            'description' => 'Tab EV Market merangkum pangsa pasar, tren penjualan, dan katalog kendaraan listrik di Indonesia.',
            'asset' => 'ev-market',
            'alt' => 'Indonesia EV Radar EV Charge ID',
        ],
    ],

    'cta_feature' => 'Mulai dengan EV Charge ID',
    'back' => 'Daftar fitur',

    'support' => [
        'eyebrow' => 'OBD + Vehicle Insights',
        'title' => 'Telemetri kendaraan, hadir sebagai insight yang bisa dipahami.',
        'description' => 'Hubungkan data kendaraan melalui OBD untuk melihat informasi perjalanan dan kondisi kendaraan dalam cockpit EV Charge ID. Data ini membantu Anda memahami kebiasaan berkendara dan merawat kendaraan berdasarkan konteksnya.',
        'cta' => 'Bawa insight ini ke perjalanan Anda',
        'alt' => 'Cockpit kendaraan dengan telemetry OBD EV Charge ID',
    ],

    // Section "Jaringan SPKLU Indonesia" — video + peta stylized, dekoratif
    // tanpa titik data SPKLU (spec 2026-12-31).
    'network' => [
        'eyebrow' => 'Jaringan SPKLU Indonesia',
        'title' => 'Jaringan isi daya yang terus tumbuh di seluruh Indonesia.',
        'lede' => 'Dari Medan sampai Papua, jaringan SPKLU lintas operator terus bertambah. Lihat ilustrasi jangkauannya, lalu jelajahi peta lengkap dengan pencarian dan filter di aplikasi.',
        'video_caption' => 'Simulasi pengisian daya di SPKLU',
        'map_caption' => 'Ilustrasi jangkauan kota-kota besar',
        'map_note' => 'Ilustrasi jangkauan — jelajahi peta lengkap di aplikasi.',
        'cta' => 'Jelajahi peta lengkap di aplikasi',
    ],

    'faq' => [
        'eyebrow' => 'Pertanyaan umum',
        'title' => 'Pertanyaan yang sering diajukan pengguna EV.',
        // Pertanyaan disusun dari search intent nyata pengguna EV Indonesia di
        // Google; JSON-LD FAQPage memakai array ini juga.
        'items' => [
            [
                'question' => 'Di mana lokasi SPKLU terdekat?',
                'answer' => 'EV Charge ID menyediakan peta SPKLU dengan pencarian dan penanda jumlah titik di tiap area, sehingga Anda dapat melihat pilihan titik isi di sekitar lokasi atau rute Anda tanpa membuka beberapa aplikasi sekaligus.',
            ],
            [
                'question' => 'Berapa tarif charging di SPKLU?',
                'answer' => 'Setiap provider menetapkan tarif dan biaya admin yang berbeda. Di aplikasi, daftar provider beserta tarifnya tersedia dalam satu tempat sehingga perbandingan bisa dilakukan sebelum Anda berangkat.',
            ],
            [
                'question' => 'Apakah charging mobil listrik lebih hemat daripada bensin?',
                'answer' => 'Jawabannya bergantung pada tarif listrik dan pola berkendara Anda. EV Charge ID mencatat setiap sesi charging — energi, durasi, dan biaya — sehingga pengeluaran riil dapat dilihat dari riwayat Anda sendiri, bukan dari perkiraan umum.',
            ],
            [
                'question' => 'Bagaimana cara mengecek kesehatan baterai mobil listrik (SOH)?',
                'answer' => 'State of Health (SOH) menggambarkan kondisi baterai dibandingkan kapasitas awalnya. EV Charge ID membaca data ini melalui OBD2 dan menampilkannya di My EV — sangat cocok untuk mengecek kondisi mobil bekas sebelum membeli, memastikan kondisi mobil baru, atau untuk pencatatan berkala secara mandiri.',
            ],
            [
                'question' => 'Bagaimana merencanakan perjalanan jauh dengan mobil listrik?',
                'answer' => 'Perjalanan jauh dengan EV perlu memperhitungkan titik isi di sepanjang rute. Trip Planner membantu menyiapkan charging stop dan kebutuhan energi sebelum Anda berangkat.',
            ],
            [
                'question' => 'Bagaimana mengetahui efisiensi mobil listrik saya?',
                'answer' => 'Efisiensi EV umumnya dinyatakan dalam km per kWh. Dari sesi charging yang tercatat, Charging Analytics menampilkan pola biaya dan efisiensi penggunaan kendaraan Anda.',
            ],
            [
                'question' => 'Bagaimana perkembangan pasar mobil listrik di Indonesia?',
                'answer' => 'Tab EV Market merangkum pangsa pasar, tren penjualan bulanan, dan katalog kendaraan listrik di Indonesia dalam satu tampilan.',
            ],
            [
                'question' => 'Aplikasi apa yang cocok untuk pendamping mobil listrik di Indonesia?',
                'answer' => 'EV Charge ID menggabungkan peta SPKLU, pencatatan sesi charging, analitik biaya, kesehatan baterai, hingga insight OBD dalam satu aplikasi — dibuat untuk pemilik kendaraan listrik di Indonesia.',
            ],
        ],
    ],

    'stats' => [
        'eyebrow' => 'Data langsung dari jaringan SPKLU',
        'locations_label' => 'Lokasi SPKLU',
        'locations_hint' => 'Titik pengisian aktif',
        'charging_label' => 'Titik Charging',
        'charging_hint' => 'Seluruh konektor, semua tipe',
        'providers_label' => 'Operator Charging',
        'providers_hint' => 'Jaringan terhubung di aplikasi',
        'open_aria_locations' => 'Tampilkan link download aplikasi EV Charge ID',
        'open_aria_charging' => 'Tampilkan rincian tipe konektor dan link download aplikasi',
        'open_aria_providers' => 'Tampilkan daftar provider dan link aplikasinya',
        'panel_locations_title' => 'Temukan semuanya di EV Charge ID',
        'panel_locations_copy' => 'Seluruh titik ini bisa dicari, difilter, dan dinavigasikan langsung dari aplikasi EV Charge ID.',
        'panel_charging_title' => 'Setiap tipe konektor, satu aplikasi',
        'panel_charging_copy' => 'Rincian di bawah dihitung langsung dari data yang sama dengan peta di aplikasi.',
        'panel_providers_title' => 'Operator yang terhubung',
        'panel_providers_copy' => 'Setiap operator di bawah terhubung di aplikasi — unduh aplikasinya untuk top up dan mulai isi daya.',
        'close_aria' => 'Tutup panel statistik',
        'types_title' => 'Rincian tipe konektor',
        'types_note' => 'Tipe plug dilacak untuk sebagian sumber; sisanya tercatat sebagai Lainnya.',
        'tiers_title' => 'Rincian tier kecepatan',
        'tiers_note' => 'Jumlah lokasi per tier kecepatan charging.',
        'provider_app_aria' => 'Unduh aplikasi :name',
        'provider_web_aria' => 'Situs web :name',
        'provider_stats_aria' => ':name — :locations lokasi, :chargers charging point',
    ],

    'download' => [
        'eyebrow' => 'Siap melihatnya sendiri?',
        'title' => 'Lebih siap di setiap perjalanan listrik.',
        'copy' => 'Mulai dengan EV Charge ID dan jadikan data kendaraan bagian dari keputusan harian Anda.',
        'badges_aria' => 'Pilihan unduh aplikasi',
        'play_aria' => 'Download EV Charge ID dari Google Play',
        'store_aria' => 'Download EV Charge ID dari App Store',
        'qr_title' => 'Scan QR Code dari ponsel Anda',
        'qr_desc' => 'Arahkan kamera ponsel ke kode ini untuk membuka halaman download di ponsel Anda.',
        'qr_alt' => 'QR Code menuju halaman download EV Charge ID',
    ],
];
