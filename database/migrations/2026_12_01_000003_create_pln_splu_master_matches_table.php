<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Match canonical pln (master label CSV) ↔ canonical pln_splu — sumber
 * warisan kategori_tol/kategori_lokasi/provinsi/kota saat hydration
 * (spec kurasi 2026-12-01, Task A).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('ev')->create('pln_splu_master_matches', function (Blueprint $table) {
            $table->id();
            $table->string('pln_splu_external_id', 64)->index();
            $table->unsignedBigInteger('master_station_id')->index();
            $table->unsignedInteger('distance_m');
            $table->unsignedInteger('similarity_pct');
            $table->timestamps();
            $table->unique(['pln_splu_external_id', 'master_station_id'], 'pln_splu_master_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('ev')->dropIfExists('pln_splu_master_matches');
    }
};
