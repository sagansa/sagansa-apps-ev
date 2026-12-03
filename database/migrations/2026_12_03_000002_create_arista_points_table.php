<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Titik SPKLU Arista Power (Astra) — sumber kebenaran jaringan Arista
 * (fetch tools/fetch_arista.py, login OTP WhatsApp + session cache).
 * Diisi via `spklu:sync-arista` /
 * POST /api/v1/internal/spklu/arista-import. Upsert by external_id
 * (STRING, Id station API Arista) — replace-semantics: titik yang hilang
 * dari snapshot dihapus. Blob raw_payload menyimpan chargepoint + konektor
 * + tarif (PBJT-TL/PPN/service fee) per titik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('ev')->create('arista_points', function (Blueprint $table) {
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
        Schema::connection('ev')->dropIfExists('arista_points');
    }
};
