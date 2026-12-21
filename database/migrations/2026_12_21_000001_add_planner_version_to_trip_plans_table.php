<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stempel versi logika planner pada tiap plan tersimpan (tingkat C).
 *
 * Failover DB tidak lagi menyajikan plan dari logika planner lama: plan
 * pra-perbaikan-tol (mis. rute non-tol JKT-SBY) bisa berbahaya bila disajikan
 * seolah hasil segar saat planner mati. Failover kini hanya melayani plan
 * dengan versi yang sama dgn konstanta PLANNER_VERSION aktif.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trip_plans', function (Blueprint $table) {
            $table->string('planner_version')->nullable()->after('vehicle')
                ->index();
        });
    }

    public function down(): void
    {
        Schema::table('trip_plans', function (Blueprint $table) {
            $table->dropIndex(['planner_version']);
            $table->dropColumn('planner_version');
        });
    }
};
