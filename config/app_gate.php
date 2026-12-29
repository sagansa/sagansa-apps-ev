<?php

// App Gate — request signing HMAC (spec 2026-12-26-app-gate-request-signing-design.md).
// Mode: off (default, dev/CI) | log (invalid hanya di-log) | enforce (tolak 401).
// Secret HANYA lewat env — tidak pernah di-commit. Secret _PREV untuk rotasi:
// selama masa transisi secret lama & baru sama-sama sah.
return [
    'mode' => env('APP_GATE_MODE', 'off'),
    'timestamp_window' => (int) env('APP_GATE_TIMESTAMP_WINDOW', 300),
    'nonce_ttl' => (int) env('APP_GATE_NONCE_TTL', 600),
    // Store cache nonce — REVISI 2026-12-29: default null = store default
    // (CACHE_STORE). Di production shared hosting set 'file' agar gerbang
    // TIDAK menyentuh MySQL sama sekali — mengurangi beban koneksi bersamaan
    // saat gelombang sinkron SPKLU (SQLSTATE[HY000][2002] EPERM 2026-12-29).
    'nonce_store' => env('APP_GATE_CACHE_STORE'),
    'clients' => array_filter([
        'android-store' => array_values(array_filter([
            env('APP_GATE_SECRET_ANDROID_STORE'),
            env('APP_GATE_SECRET_ANDROID_STORE_PREV'),
        ])),
        'android-ias' => array_values(array_filter([
            env('APP_GATE_SECRET_ANDROID_IAS'),
            env('APP_GATE_SECRET_ANDROID_IAS_PREV'),
        ])),
        'ios' => array_values(array_filter([
            env('APP_GATE_SECRET_IOS'),
            env('APP_GATE_SECRET_IOS_PREV'),
        ])),
        'extension' => array_values(array_filter([
            env('APP_GATE_SECRET_EXTENSION'),
        ])),
        'tools' => array_values(array_filter([
            env('APP_GATE_SECRET_TOOLS'),
        ])),
    ]),
];
