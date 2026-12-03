<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penyimpanan permanen hasil trip planner (tingkat C):
 * riwayat per-user, analitik koridor populer, dan sumber failover —
 * planner mati sekalipun, plan koridor populer tetap tersaji
 * (docs/ev-routing-engine-design.md §7.6 + diskusi cache 2026-12-03).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_plans', function (Blueprint $table) {
            $table->uuid('plan_uuid')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('origin_lat', 10, 7);
            $table->decimal('origin_lon', 10, 7);
            $table->decimal('dest_lat', 10, 7);
            $table->decimal('dest_lon', 10, 7);
            // Kanonikalisasi koridor: "jakarta>bandung|hyundai-ioniq5-lr" (tingkat B).
            $table->string('corridor_key')->nullable()->index();
            // true = plan ini dihitung dari titik anchor kota (bukan titik persis user).
            $table->boolean('is_corridor')->default(false);
            $table->string('vehicle', 64);
            $table->json('summary');     // ringkasan: jarak, durasi, energi, SoC, toll/ferry
            $table->json('response');    // respons lengkap planner (termasuk daftar charger)
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['corridor_key', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_plans');
    }
};
