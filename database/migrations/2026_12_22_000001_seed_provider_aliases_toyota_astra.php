<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Alias operator Toyota → nama resmi "Toyota Charging Stations" (provider
 * BARU — belum ada di production, berbeda dengan HVT yang eksisting era
 * CSV). Dipakai hydration jalur generik (spec 2026-12-22) via
 * ProviderAlias::resolveName sehingga auto-create provider saat ingest
 * pertama lahir dengan nama resmi yang stabil — tidak pernah bernama slug
 * source. Idempoten (kolom alias unik). Ejaan alias lowercase-trim sesuai
 * normalisasi petaAlias().
 */
return new class extends Migration
{
    private const ALIAS_TOYOTA = [
        'toyota charging stations' => 'Toyota Charging Stations',
    ];

    public function up(): void
    {
        foreach (self::ALIAS_TOYOTA as $alias => $namaResmi) {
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
            ->whereIn('alias', array_keys(self::ALIAS_TOYOTA))
            ->delete();
    }
};
