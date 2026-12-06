<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alias operator STROOM → nama resmi "Stroom" (era CSV master, sudah ada
 * di production — FixJunkProviders merapikan 'STROOM' ke 'Stroom').
 * Dipakai hydration jalur generik (pola charge_plus/astra_otopower
 * 2026-12-06) via ProviderAlias::resolveName sebagai proteksi ejaan:
 * operator snapshot fetcher hari ini "Stroom" exact-match nama resmi,
 * jadi alias ini tidak mengubah resolusi, hanya menutup kasus fetcher
 * nanti mengubah ejaan. Idempoten (kolom alias unik). Ejaan alias
 * lowercase-trim sesuai normalisasi petaAlias().
 */
return new class extends Migration
{
    private const ALIAS_STROOM = [
        'stroom' => 'Stroom',
    ];

    public function up(): void
    {
        foreach (self::ALIAS_STROOM as $alias => $namaResmi) {
            DB::connection('ev')->table('provider_aliases')->updateOrInsert(
                ['alias' => $alias],
                ['provider_name' => $namaResmi,
                 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    public function down(): void
    {
        DB::connection('ev')->table('provider_aliases')
            ->whereIn('alias', array_keys(self::ALIAS_STROOM))
            ->delete();
    }
};
