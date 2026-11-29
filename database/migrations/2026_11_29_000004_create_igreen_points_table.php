<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Titik SPKLU iGreen+ (CS Energy) — sumber kebenaran jaringan iGreen+
 * (fetch tools/fetch_igreen.py). Diisi via `spklu:sync-igreen` /
 * POST /api/v1/internal/spklu/igreen-import. Upsert by external_id
 * (STRING, staSn numerik ber-prefix-nol dari API iGreen) —
 * replace-semantics: titik yang hilang dari snapshot dihapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('ev')->create('igreen_points', function (Blueprint $table) {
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
        Schema::connection('ev')->dropIfExists('igreen_points');
    }
};
