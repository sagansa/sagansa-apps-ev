<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alias operator MyPertamina → nama resmi "Pertamina". Operator snapshot
 * dari fetcher memakai brandName API verbatim "PERTAMINA" (kapital) — TIDAK
 * exact-match nama resmi, jadi perlu alias agar hydration jalur generik
 * (standar HVT 2026-12-14, pola astra_otopower) memakai provider existing
 * dan auto-create tidak pernah terpicu. Brand lain di snapshot MyPertamina
 * (CAZGO/VOLTRON/IGREEN+/SSK/STARVO/SPBU) tidak di-ingest sama sekali —
 * dibuang filter spklu.provider_source_operator_filters sebelum staging.
 * Idempoten (kolom alias unik). Ejaan alias lowercase-trim sesuai
 * normalisasi petaAlias().
 */
return new class extends Migration
{
    private const ALIAS_MYPERTAMINA = [
        'pertamina' => 'Pertamina',
    ];

    public function up(): void
    {
        foreach (self::ALIAS_MYPERTAMINA as $alias => $namaResmi) {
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
            ->whereIn('alias', array_keys(self::ALIAS_MYPERTAMINA))
            ->delete();
    }
};
