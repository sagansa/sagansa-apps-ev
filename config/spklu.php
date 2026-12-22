<?php

use App\Services\CanonicalStationHydrateService;

/**
 * Konfigurasi serving SPKLU (lapisan kanonik charging_stations).
 *
 * `serving_source` memilih source mana yang di-serving oleh GET /api/v1/spklu
 * (ESDM vs PLN). Data dari source lain tetap dipertahankan di tabel, hanya
 * tidak disajikan. Switch source cukup lewat env — tanpa perubahan kode.
 *
 * Coordinate codec (v1): enkripsi koordinat agar tidak terbaca di network inspect.
 * - coord_secret: kunci rahasia (bump versi = ganti kunci)
 * - coord_codec_version: versi hash di dalam digest
 * - coord_codec_enforce: bila true, SEMUA response ter-encode (setelah app lama punah)
 */
return [
    'serving_source' => env('SPKLU_SERVING_SOURCE', CanonicalStationHydrateService::SOURCE_PLN),

    'coord_secret' => env('SPKLU_COORD_SECRET', ''),
    'coord_codec_version' => env('SPKLU_COORD_CODEC_VERSION', 'v1'),
    'coord_codec_enforce' => env('SPKLU_COORD_CODEC_ENFORCE', false),

    // Token bearer untuk ingest machine-to-machine (pipeline runner → backend).
    // Kosong = endpoint ingest menolak SEMUA request.
    'ingest_token' => env('SPKLU_INGEST_TOKEN', ''),

    // Sanity gate import Voltron: titik diterima < ratio × baseline aktif → tolak.
    'voltron_gate_ratio' => 0.8,

    // Sanity gate import Terra Charge (pola voltron_gate_ratio).
    'terra_charge_gate_ratio' => 0.8,

    // Sanity gate import E-Charge International (pola voltron_gate_ratio).
    'echarge_intl_gate_ratio' => 0.8,

    // Sanity gate import iGreen+ (pola voltron_gate_ratio).
    'igreen_gate_ratio' => 0.8,

    // Sanity gate import INVI (pola voltron_gate_ratio).
    'invi_gate_ratio' => 0.8,

    // Sanity gate import Buzz ID (pola voltron_gate_ratio).
    'buzz_id_gate_ratio' => 0.8,

    // Sanity gate import pln_splu (pola voltron_gate_ratio).
    'pln_splu_gate_ratio' => 0.8,

    // Sanity gate import Arista Power (pola voltron_gate_ratio).
    'arista_gate_ratio' => 0.8,

    // Sumber yang dilayani lewat jalur generik provider_points (spec
    // 2026-12-04) — route /internal/spklu/{source}-import + staging tunggal.
    // Provider lama (voltron dkk.) TIDAK pindah ke sini.
    // WAJIB: source baru di sini juga harus punya entri operator default di
    // PROVIDER_SNAPSHOT_DEFAULT_OPERATOR (CanonicalStationHydrateService) —
    // bila tidak, operator kosong auto-create Provider bernama slug source.
    'provider_sources_generic' => ['hvt', 'dayagreen', 'charge_plus', 'astra_otopower', 'stroom', 'starvo', 'mypertamina', 'mywuling', 'parking_plus', 'cazgo', 'rhecharge', 'myhyundai_id', 'toyota_astra'],

    // Sanity gate import jalur generik per-source (pola *_gate_ratio di
    // atas; source tak terdaftar memakai default 0.8 di service).
    'provider_gate_ratios' => ['hvt' => 0.8, 'dayagreen' => 0.8, 'charge_plus' => 0.8, 'astra_otopower' => 0.8, 'stroom' => 0.8, 'starvo' => 0.8, 'mypertamina' => 0.8, 'mywuling' => 0.8, 'parking_plus' => 0.8, 'cazgo' => 0.8, 'rhecharge' => 0.8, 'myhyundai_id' => 0.8, 'toyota_astra' => 0.8],

    // ID kategori Dealer dari /queryChargingStationSort My WULING+.
    // Kategori ini diverifikasi lagi di backend pada batas ingest.
    'mywuling_dealer_category_id' => '2',

    // Filter operator per-point jalur generik (keputusan 2026-12-14): source
    // yang terdaftar hanya meng-ingest titik ber-operator di allowlist —
    // sisanya dibuang SEBELUM gate (counter `excluded` di stats import).
    // MyPertamina multi-brand (CAZGO/VOLTRON/IGREEN+ dkk. sudah tercakup
    // snapshot provider masing-masing) — hanya brand PERTAMINA yang lolos.
    // Ejaan nilai lowercase-trim (dicocokkan dengan operator ternormalisasi).
    'provider_source_operator_filters' => ['mypertamina' => ['pertamina']],

    // Source katalog tanpa konektor di jalur generik (keputusan 2026-12-22;
    // konsumen pertama toyota_astra): titik tetap di-hydrate walau konektor
    // [] — total_konektor 0, tanpa charger box anak, type_charge dari label
    // situs (CanonicalStationHydrateService::deriveCatalogTypeCharge),
    // availability 'unknown' (pola OCM). Sumber tidak menyediakan
    // daya/gun/konektor — jangan fabricate. Source di luar whitelist:
    // konektor kosong tetap berarti tidak layak hydrate (staging saja,
    // pola myhyundai dealer).
    'provider_source_catalog_sources' => ['toyota_astra'],

    // ESDM dilayani atau tidak (spec kurasi 2026-12-01: default FALSE —
    // ESDM didrop dari serving sampai proyek pemeriksaan data jangka panjang).
    'esdm_in_serving' => env('SPKLU_ESDM_IN_SERVING', false),

    // Prefix nama_lokasi di master PLN yang di-override data fetch provider —
    // di-exclude dari serving saat adaptor kanonik provider-nya aktif.
    'pln_slice_prefixes' => ['(VOLTRON)', '(TERRA CHARGE)', '(iGreen+)', '(iGreen +)'],
];
