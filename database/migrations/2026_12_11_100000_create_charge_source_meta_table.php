<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Metadata sumber untuk sesi charging — dipisah dari `charges` dengan sengaja.
 *
 * Alasannya: `charges` adalah tabel besar. Menambah 10 kolom lewat
 * `ALTER TABLE` mengunci tabel saat produksi, dan belum ada staging untuk
 * memverifikasi. Tabel terpisah membuat migrasi ini `CREATE TABLE` saja —
 * nol lock pada tabel existing.
 *
 * Sesi lama tidak punya baris di sini; accessor di model `Charge`
 * mengembalikan null (`unknown`) untuk mereka.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::connection('ev')->hasTable('charge_source_meta')) {
            Schema::connection('ev')->create('charge_source_meta', function (Blueprint $table) {
                $table->id();
                $table->uuid('charge_id')->unique();
                $table->string('cost_source', 20)->nullable();
                $table->string('kwh_source', 20)->nullable();
                $table->string('date_source', 20)->nullable();
                $table->double('discount_amount')->nullable();
                $table->double('billable_kwh')->nullable();
                $table->double('tariff_per_kwh')->nullable();
                $table->string('payment_method', 40)->nullable();
                $table->double('power_kw')->nullable();
                $table->json('external_refs')->nullable();
                $table->string('primary_ref', 100)->nullable();
                $table->string('tariff_id', 100)->nullable();
                $table->timestamps();

                $table->index(['cost_source'], 'charge_meta_cost_source_index');
                $table->index(['kwh_source'], 'charge_meta_kwh_source_index');
                $table->index('primary_ref', 'charge_meta_primary_ref_index');
            });
        }
    }

    public function down(): void
    {
        Schema::connection('ev')->dropIfExists('charge_source_meta');
    }
};