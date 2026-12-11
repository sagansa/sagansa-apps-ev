<?php

/**
 * Tarif PLN + aturan diskon home charging.
 *
 * Disimpan di server (bukan hanya di client) karena biaya sesi disimpan oleh
 * server dan harus bisa dihitung ulang saat tarif berubah. Nilai golongan
 * disalin dari `PlnTariffTable.defaultTariffs` di KMP agar keduanya sepadan.
 *
 * Diskon home charging terverifikasi dari tagihan nyata pengguna (Maret 2026):
 * energi di jendela 22:00-05:00 mendapat potongan 30%, dihitung pada tarif
 * golongan. Contoh: 103,84 kWh x 30% = 31,15 kWh; 31,15 x 1.699,53 ~= Rp52.945.
 */
return [
    'version' => '2026-12-11',
    'currency' => 'IDR',

    'golongan' => [
        ['id' => 'r1-900', 'label' => 'Rumah tangga 900 VA', 'tariff_per_kwh' => 1352.0, 'ppn_rate' => 0.0],
        ['id' => 'r1-1300-2200', 'label' => 'Rumah tangga 1.300 / 2.200 VA', 'tariff_per_kwh' => 1444.70, 'ppn_rate' => 0.0],
        ['id' => 'r2-3500-6600', 'label' => 'Rumah tangga 3.500-5.500 VA', 'tariff_per_kwh' => 1444.70, 'ppn_rate' => 0.0],
        ['id' => 'r3-6600plus', 'label' => 'Rumah tangga >= 6.600 VA', 'tariff_per_kwh' => 1699.53, 'ppn_rate' => 0.11],
        ['id' => 'b1-2200', 'label' => 'Bisnis kecil 450-2.200 VA', 'tariff_per_kwh' => 1444.70, 'ppn_rate' => 0.0],
        ['id' => 'b2-6600-200k', 'label' => 'Bisnis 6.600-200 kVA', 'tariff_per_kwh' => 1444.70, 'ppn_rate' => 0.11],
        ['id' => 'b3-200kplus', 'label' => 'Bisnis besar > 200 kVA', 'tariff_per_kwh' => 1114.74, 'ppn_rate' => 0.11],
        ['id' => 'i1-14000', 'label' => 'Industri kecil <= 14 kVA', 'tariff_per_kwh' => 1114.74, 'ppn_rate' => 0.11],
        ['id' => 'i2-200k', 'label' => 'Industri menengah 14-200 kVA', 'tariff_per_kwh' => 1114.74, 'ppn_rate' => 0.11],
    ],

    // PPJ per daerah. Jakarta memakai 2,4%; luar Jakarta 8% (default konservatif).
    'ppj' => [
        'jakarta_keywords' => ['jakarta', 'dki'],
        'jakarta_rate' => 0.024,
        'default_rate' => 0.08,
    ],

    'discount' => [
        'window_start' => '22:00',
        'window_end' => '05:00',
        'rate' => 0.30,
        'timezone' => 'Asia/Jakarta',
        'effective_from' => '2026-01-01',
    ],
];
