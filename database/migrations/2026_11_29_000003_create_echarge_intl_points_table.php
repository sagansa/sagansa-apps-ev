<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Titik SPKLU E-Charge International — sumber kebenaran jaringan E-Charge
 * (fetch tools/fetch_echarge_intl.py). Diisi via `spklu:sync-echarge-intl` /
 * POST /api/v1/internal/spklu/echarge-intl-import. Upsert by external_id
 * (STRING, chargingStationId numerik dari API) — replace-semantics: titik
 * yang hilang dari snapshot dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('ev')->create('echarge_intl_points', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 64)->unique();
            $table->string('nama')->nullable();
            $table->text('alamat')->nullable();
            $table->string('kota')->nullable();
            $table->string('provinsi')->nullable();
            $table->decimal('latitude', 12, 8)->nullable()->index();
            $table->decimal('longitude', 12, 8)->nullable()->index();
            $table->string('operator')->nullable();
            $table->string('status')->nullable();
            $table->unsignedInteger('jumlah_poin')->default(0);
            $table->json('konektor')->nullable();
            $table->json('raw_payload')->nullable();
            $table->datetime('diambil_pada')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('ev')->dropIfExists('echarge_intl_points');
    }
};
