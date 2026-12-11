<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom sumber data untuk pencatatan tanpa gesekan.
 *
 * `kwh_source`/`cost_source` menggantikan boolean `is_kwh_measured` yang terlalu
 * kasar untuk membedakan hasil ukur, hitungan, dan perkiraan. Boolean lama
 * DIPERTAHANKAN agar data dan query eksisting tetap jalan.
 *
 * `external_refs` menyimpan semua rujukan transaksi dari bukti (mis. `247562`
 * dari My Hyundai + `101169` dari Voltron untuk sesi yang sama) — satu kolom ID
 * tunggal tidak cukup karena satu sesi bisa tercatat di dua aplikasi.
 *
 * Additive + nullable; sesi lama tidak terpengaruh.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'discount_amount', 'cost_source', 'kwh_source', 'external_refs',
        'primary_ref', 'date_source', 'billable_kwh', 'tariff_per_kwh',
        'payment_method', 'power_kw',
    ];

    public function up(): void
    {
        Schema::connection('ev')->table('charges', function (Blueprint $table) {
            if (! Schema::connection('ev')->hasColumn('charges', 'discount_amount')) {
                $table->double('discount_amount')->nullable()->after('total_cost');
            }
            if (! Schema::connection('ev')->hasColumn('charges', 'cost_source')) {
                $table->string('cost_source', 20)->default('unknown')->after('discount_amount');
            }
            if (! Schema::connection('ev')->hasColumn('charges', 'kwh_source')) {
                $table->string('kwh_source', 20)->default('unknown')->after('is_kwh_measured');
            }
            if (! Schema::connection('ev')->hasColumn('charges', 'external_refs')) {
                $table->json('external_refs')->nullable()->after('tariff_id');
            }
            if (! Schema::connection('ev')->hasColumn('charges', 'primary_ref')) {
                $table->string('primary_ref', 100)->nullable()->after('external_refs');
            }
            if (! Schema::connection('ev')->hasColumn('charges', 'date_source')) {
                $table->string('date_source', 20)->default('stated')->after('date');
            }
            if (! Schema::connection('ev')->hasColumn('charges', 'billable_kwh')) {
                $table->double('billable_kwh')->nullable()->after('kWh');
            }
            if (! Schema::connection('ev')->hasColumn('charges', 'tariff_per_kwh')) {
                $table->double('tariff_per_kwh')->nullable()->after('billable_kwh');
            }
            if (! Schema::connection('ev')->hasColumn('charges', 'payment_method')) {
                $table->string('payment_method', 40)->nullable()->after('tariff_per_kwh');
            }
            if (! Schema::connection('ev')->hasColumn('charges', 'power_kw')) {
                $table->double('power_kw')->nullable()->after('payment_method');
            }
        });

        $indexes = collect(Schema::connection('ev')->getIndexes('charges'))->pluck('name');
        if (! $indexes->contains('charges_user_primary_ref_index')) {
            Schema::connection('ev')->table('charges', function (Blueprint $table) {
                $table->index(['user_id', 'primary_ref'], 'charges_user_primary_ref_index');
            });
        }

        // Backfill kwh_source dari boolean lama. `is_kwh_measured = 1` berarti
        // angka berasal dari alat ukur; `0` berarti hasil rumus ΔSoC × kapasitas.
        DB::connection('ev')->table('charges')->where('is_kwh_measured', true)
            ->update(['kwh_source' => 'measured']);
        DB::connection('ev')->table('charges')->where('is_kwh_measured', false)
            ->update(['kwh_source' => 'soc_estimate']);

        // cost_source TIDAK ditebak: sesi lama dibiarkan `unknown` agar laporan
        // tidak mengklaim kepastian yang tidak dimiliki.
    }

    public function down(): void
    {
        $indexes = collect(Schema::connection('ev')->getIndexes('charges'))->pluck('name');
        if ($indexes->contains('charges_user_primary_ref_index')) {
            Schema::connection('ev')->table('charges', function (Blueprint $table) {
                $table->dropIndex('charges_user_primary_ref_index');
            });
        }

        foreach (self::COLUMNS as $column) {
            if (Schema::connection('ev')->hasColumn('charges', $column)) {
                Schema::connection('ev')->table('charges', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
