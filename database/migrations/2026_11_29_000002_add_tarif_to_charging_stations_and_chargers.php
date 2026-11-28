<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom tarif provider-native (JSON nullable) di kanonik — bentuk isi
 * mengikuti tiap provider (spec ingest Terra): Terra mengisi harga_stasiun
 * {price_per_unit_ac/dc/electricity, currency} di station dan harga per
 * charger di charger box. Null untuk provider tanpa harga (PLN, Voltron).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charging_stations', function (Blueprint $table) {
            $table->json('tarif')->nullable()->after('harga_layanan');
        });

        Schema::table('charging_station_chargers', function (Blueprint $table) {
            $table->json('tarif')->nullable()->after('harga_layanan');
        });
    }

    public function down(): void
    {
        Schema::table('charging_stations', function (Blueprint $table) {
            $table->dropColumn('tarif');
        });

        Schema::table('charging_station_chargers', function (Blueprint $table) {
            $table->dropColumn('tarif');
        });
    }
};
