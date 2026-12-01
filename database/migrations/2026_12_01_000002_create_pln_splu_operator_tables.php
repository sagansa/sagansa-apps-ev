<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Match kembaran operator↔pln_splu + daftar operator yang datanya
 * disetujui menggantikan kembaran pln_splu (spec kurasi 2026-12-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('ev')->create('pln_splu_operator_matches', function (Blueprint $table) {
            $table->id();
            $table->string('pln_splu_external_id', 64)->index();
            $table->unsignedBigInteger('charging_station_id')->index();
            $table->string('operator', 120);
            $table->unsignedInteger('distance_m');
            $table->unsignedInteger('similarity_pct');
            $table->timestamps();
            $table->unique(['pln_splu_external_id', 'charging_station_id'], 'pln_splu_operator_unique');
        });

        Schema::connection('ev')->create('operator_data_disetujui', function (Blueprint $table) {
            $table->id();
            $table->string('operator_name', 120)->unique();
            $table->datetime('disetujui_pada')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('ev')->dropIfExists('operator_data_disetujui');
        Schema::connection('ev')->dropIfExists('pln_splu_operator_matches');
    }
};
