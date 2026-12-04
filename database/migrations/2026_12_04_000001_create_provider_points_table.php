<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staging generik titik SPKLU provider fetch (spec 2026-12-04) — SATU tabel
 * untuk semua source jalur generik (kolom `source`), menggantikan pola
 * tabel-per-provider. Tabel lama (voltron_points dkk.) tetap hidup untuk
 * provider lama — tidak dimigrasi. Diisi via
 * POST /api/v1/internal/spklu/{source}-import (runner pipeline, bearer
 * SPKLU_INGEST_TOKEN). Upsert by (source, external_id) — replace-semantics:
 * titik yang hilang dari snapshot dihapus. external_id string 64: HVT
 * memakai hex 24 karakter ('6aa0e27991f76d6be865a57a'), bukan int.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('ev')->create('provider_points', function (Blueprint $table) {
            $table->id();
            $table->string('source', 32)->index();
            $table->string('external_id', 64);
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
            $table->unique(['source', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::connection('ev')->dropIfExists('provider_points');
    }
};
