<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alias operator HVT/GaadinEV → nama resmi "HVT Charging" (provider id 18
 * era CSV master, sudah ada di production). Dipakai hydration jalur
 * generik (spec 2026-12-04) via ProviderAlias::resolveName sehingga
 * auto-create provider tidak pernah terpicu untuk HVT. Idempoten (kolom
 * alias unik). Ejaan alias lowercase-trim sesuai normalisasi petaAlias().
 *
 * Catatan: alias 'hvt' sengaja TIDAK di-seed — provider lama pln_splu
 * memakai operator 'HVT' dan kurasi HVT di sana out of scope; snapshot
 * HVT sendiri memakai operator 'GaadinEV (HighVolt Technology)'.
 */
return new class extends Migration
{
    private const ALIAS_HVT = [
        'gaadinev' => 'HVT Charging',
        'gaadinev (highvolt technology)' => 'HVT Charging',
    ];

    public function up(): void
    {
        foreach (self::ALIAS_HVT as $alias => $namaResmi) {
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
            ->whereIn('alias', array_keys(self::ALIAS_HVT))
            ->delete();
    }
};
