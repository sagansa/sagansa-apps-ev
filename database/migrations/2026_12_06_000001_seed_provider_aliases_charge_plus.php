<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alias operator ChargePlus → nama resmi "Charge+" (provider era CSV
 * master, sudah ada di production). Dipakai hydration jalur generik
 * (pola dayagreen 2026-12-06) via ProviderAlias::resolveName sehingga
 * auto-create provider tidak pernah terpicu untuk ChargePlus — operator
 * snapshot dari fetcher "ChargePlus" TIDAK exact-match nama resmi.
 * Idempoten (kolom alias unik). Ejaan alias lowercase-trim sesuai
 * normalisasi petaAlias().
 */
return new class extends Migration
{
    private const ALIAS_CHARGE_PLUS = [
        'chargeplus' => 'Charge+',
        'charge plus' => 'Charge+',
        'charge-plus' => 'Charge+',
        'charge+' => 'Charge+',
    ];

    public function up(): void
    {
        foreach (self::ALIAS_CHARGE_PLUS as $alias => $namaResmi) {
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
            ->whereIn('alias', array_keys(self::ALIAS_CHARGE_PLUS))
            ->delete();
    }
};
