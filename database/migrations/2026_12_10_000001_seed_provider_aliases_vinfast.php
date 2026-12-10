<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alias operator 'vinfast' → nama resmi "VinFast" (pola stroom 2026-12-06).
 * Operator titik snapshot hari ini = brand asli (PLN/EVCuzz/…), sehingga
 * alias ini hanya menutup fallback bila operator kosong dan hydrate memakai
 * PROVIDER_SNAPSHOT_DEFAULT_OPERATOR. Idempoten (alias unik).
 */
return new class extends Migration
{
    private const ALIAS_VINFAST = [
        'vinfast' => 'VinFast',
    ];

    public function up(): void
    {
        foreach (self::ALIAS_VINFAST as $alias => $namaResmi) {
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
            ->whereIn('alias', array_keys(self::ALIAS_VINFAST))
            ->delete();
    }
};
