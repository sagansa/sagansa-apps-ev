<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Preferensi "jarak dari checkpoint odometer" per user.
 *
 * Default `false` SENGAJA: tanpa opt-in, `total_distance_km` dan metrik
 * turunannya (cost_per_km, kwh_per_100km, km_per_kwh) untuk user yang sudah
 * punya data charging TIDAK berubah satu digit pun — sama persis dengan
 * sebelum Fase A. Checkpoint hanya mengambil alih bila user menyalakannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('ev')->table('user_energy_profiles', function (Blueprint $table) {
            if (! Schema::connection('ev')->hasColumn('user_energy_profiles', 'use_checkpoint_distance')) {
                $table->boolean('use_checkpoint_distance')->default(false)->after('ppj_rate');
            }
        });
    }

    public function down(): void
    {
        Schema::connection('ev')->table('user_energy_profiles', function (Blueprint $table) {
            if (Schema::connection('ev')->hasColumn('user_energy_profiles', 'use_checkpoint_distance')) {
                $table->dropColumn('use_checkpoint_distance');
            }
        });
    }
};
