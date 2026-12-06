<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Arsitektur multi-DB (2026-12-06): users asli tinggal di DB `sagansa_user`
 * (User::$connection = 'sagansa_user'; SUCI — tidak boleh diotak-atik), data
 * EV di DB `ev`. FK `trip_plans.user_id` salah menunjuk tabel `users` milik
 * DB `ev` — id user asli tak pernah ada di sana (FK 1452 saat persist →
 * riwayat per-user selalu kosong). Ikuti desain `charging_sessions` (tanpa
 * FK): kolom + indeks tetap, integritas id dijaga aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        // SQLite (test) tidak mendukung drop FK — dan tak menerapkan FK ini.
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('trip_plans', function (Blueprint $table) {
            $table->dropForeign('trip_plans_user_id_foreign');
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('trip_plans', function (Blueprint $table) {
            $table->foreign('trip_plans_user_id')->references('id')->on('users')->nullOnDelete();
        });
    }
};
