<?php

// Response cache GET /api/v1/spklu (jalur sinkron mobile tanpa filter/nearby).
// REVISI 2026-12-29: default 'file' agar cache HIT tidak membuka koneksi
// MySQL — akar masalah SQLSTATE[HY000][2002] "Operation not permitted" di
// shared hosting saat gelombang sinkron SPKLU (limit koneksi MySQL bersamaan
// per user). Request ber-filter (search/nearby/updated_since) tidak di-cache.
return [
    'cache_store' => env('SPKLU_SERVING_CACHE_STORE', 'file'),
    'cache_ttl_minutes' => (int) env('SPKLU_SERVING_CACHE_TTL', 10),
];
