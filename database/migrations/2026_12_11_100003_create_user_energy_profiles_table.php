<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Golongan PLN + PPJ per user, disimpan sekali.
 *
 * Tanpa ini biaya charging rumah tidak bisa dihitung: struk PLN home hanya
 * memuat kWh, bukan nominal. `users` ada di koneksi lain sehingga profil
 * disimpan di koneksi `ev` tanpa FK (preseden `user_subscriptions`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::connection('ev')->hasTable('user_energy_profiles')) {
            Schema::connection('ev')->create('user_energy_profiles', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                $table->string('default_tariff_id', 100);
                $table->decimal('ppj_rate', 6, 4)->default(0);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::connection('ev')->dropIfExists('user_energy_profiles');
    }
};
