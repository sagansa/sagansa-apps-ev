<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Titik SPKLU dari API Charge.IN (SPLU PLN) — STAGING ber-approval.
 * Semua baris baru masuk sebagai 'pending'; canonical hanya menghidupkan
 * 'approved' (spec 2026-12-01-pln-splu-curation-backbone-design.md).
 * Tanpa prune otomatis: registry approval kumulatif, de-listing via reject.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('ev')->create('pln_splu_points', function (Blueprint $table) {
            $table->id();
            $table->string('external_id', 64)->unique();
            $table->string('nama')->nullable();
            $table->text('alamat')->nullable();
            $table->string('kota')->nullable();
            $table->string('provinsi')->nullable();
            $table->decimal('latitude', 12, 8)->nullable()->index();
            $table->decimal('longitude', 12, 8)->nullable()->index();
            $table->string('operator')->nullable();
            $table->string('operator_manual')->nullable();
            $table->string('status')->nullable();
            $table->string('status_persetujuan', 20)->default('pending')->index();
            $table->datetime('disetujui_pada')->nullable();
            $table->string('disetujui_oleh', 120)->nullable();
            $table->text('catatan')->nullable();
            $table->unsignedInteger('jumlah_poin')->default(0);
            $table->json('konektor')->nullable();
            $table->json('raw_payload')->nullable();
            $table->datetime('diambil_pada')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('ev')->dropIfExists('pln_splu_points');
    }
};
