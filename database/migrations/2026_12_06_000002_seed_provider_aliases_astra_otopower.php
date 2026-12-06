<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alias operator Astra Otopower → nama resmi "ASTRA OTOPOWER" (era CSV
 * master, id 577 — ejaan kapital verbatim kolom provider CSV, sudah ada di
 * production). Dipakai hydration jalur generik (pola charge_plus
 * 2026-12-06) via ProviderAlias::resolveName sehingga auto-create provider
 * tidak pernah terpicu untuk Astra Otopower — operator snapshot dari
 * fetcher "Astra Otopower" TIDAK exact-match nama resmi. Idempoten (kolom
 * alias unik). Ejaan alias lowercase-trim sesuai normalisasi petaAlias().
 */
return new class extends Migration
{
    private const ALIAS_ASTRA_OTOPOWER = [
        'astra otopower' => 'ASTRA OTOPOWER',
        'astraotopower' => 'ASTRA OTOPOWER',
        'astra-otopower' => 'ASTRA OTOPOWER',
    ];

    public function up(): void
    {
        foreach (self::ALIAS_ASTRA_OTOPOWER as $alias => $namaResmi) {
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
            ->whereIn('alias', array_keys(self::ALIAS_ASTRA_OTOPOWER))
            ->delete();
    }
};
