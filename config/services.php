<?php

return [

    'google' => [
        // Web client ID (server-side). Prefer GOOGLE_WEB_CLIENT_ID; fall back to GOOGLE_CLIENT_ID.
        'client_id' => env('GOOGLE_WEB_CLIENT_ID', env('GOOGLE_CLIENT_ID')),
        // Per-platform client IDs — accepted as alternative ID-token audiences so mobile
        // clients (which issue tokens with their own client ID) pass verification.
        'android_client_id' => env('GOOGLE_ANDROID_CLIENT_ID'),
        'ios_client_id' => env('GOOGLE_IOS_CLIENT_ID'),
    ],

    'apple' => [
        // Services ID — audience untuk web flow (Sign in with Apple JS).
        'service_id' => env('APPLE_SERVICE_ID'),
        // App bundle ID — audience untuk native iOS Sign in with Apple
        // (ASAuthorizationAppleIDProvider), yang token-nya ber-`aud` bundle ID.
        'bundle_id' => env('APPLE_BUNDLE_ID'),
        // Kredensial App Store Server API (verifikasi transaksi server-side).
        // OPTIONAL: bila kosong, register-apple memercayai klaim client (dev).
        'team_id' => env('APPLE_TEAM_ID'),
        'key_id' => env('APPLE_KEY_ID'),
        'private_key_path' => env('APPLE_PRIVATE_KEY_PATH'),
        'store_api_sandbox' => env('APPLE_STORE_API_SANDBOX', true),
    ],

    'google_play' => [
        // Package name (Android application ID) — dipakai verifikasi purchase.
        'package_name' => env('GOOGLE_PLAY_PACKAGE_NAME'),
        // OPTIONAL: path ke service account JSON untuk Play Developer API.
        'service_account_json' => env('GOOGLE_PLAY_SERVICE_ACCOUNT_JSON'),
    ],

    'admob' => [
        'client_id' => env('ADMOB_WEB_CLIENT_ID', 'ca-pub-3940256099942544'),
        'banner_slot' => env('ADMOB_WEB_BANNER_SLOT', '6300978111'),
        'enabled' => env('ADMOB_ENABLED', true),
    ],

    'openchargemap' => [
        'key' => env('OCM_API_KEY'),
        'base_url' => env('OCM_BASE_URL', 'https://api.openchargemap.io/v3/poi/'),
        // Referential data (operator, tipe konektor) — dipakai entity-resolution provider.
        'referencedata_url' => env('OCM_REFERENCEDATA_URL', 'https://api.openchargemap.io/v3/referencedata/'),
        // Negara yang di-sync ocm:sync (csv ISO-2) + default harvest nearby.
        'countries' => env('OCM_COUNTRIES', 'ID'),
        'default_country' => env('OCM_DEFAULT_COUNTRY', 'ID'),
    ],

    'trip_planner' => [
        // Planner service EV (route + energi per arah + SPKLU on-route 3-lapis).
        // Deploy di route1 bersebelahan Valhalla; detail docs/ev-routing-engine-design.md.
        'base_url' => env('TRIP_PLANNER_BASE_URL', 'http://192.168.0.127:8003'),
        // Gerbang X-API-Key di sisi planner (wajib saat planner ter-ekspos via tunnel).
        'api_key' => env('TRIP_PLANNER_API_KEY'),
        // Default 120 dtk (trip jauh); override via env TRIP_PLANNER_TIMEOUT utk rollout cepat tanpa deploy.
        'timeout' => (int) env('TRIP_PLANNER_TIMEOUT', 120),
        // Cache plan (kunci: origin/dest dibulatkan + kendaraan + SoC) — juga lapisan
        // failover: bila planner down, plan populer tetap tersaji (desain §7.6).
        'cache_ttl' => (int) env('TRIP_PLANNER_CACHE_TTL', 1800),
        'enabled' => env('TRIP_PLANNER_ENABLED', true),
        // Gerbang login (keputusan 2026-12-07): true = tamu ditolak 401
        // `login_required` (app mengarahkan ke alur login). Default false —
        // masa pengumpulan data analitik tetap terbuka.
        'require_auth' => (bool) env('TRIP_PLANNER_REQUIRE_AUTH', false),
        // Kuota harian per user (kerangka, 2026-12-07): 0 = tanpa batas.
        // Aktifkan (mis. 5) saat basis pengguna membesar.
        'daily_limit' => (int) env('TRIP_PLANNER_DAILY_LIMIT', 0),
    ],

];
