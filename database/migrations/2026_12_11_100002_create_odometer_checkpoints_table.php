<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Odometer dipisahkan dari sesi charging.
 *
 * Km pada saat charging tidak berhubungan dengan chargenya, dan tidak tersedia
 * otomatis di semua kondisi — mewajibkannya di form adalah titik putus terbesar.
 * Checkpoint boleh dicatat kapan saja; analitik periode memakai selisih
 * checkpoint pertama dan terakhir.
 *
 * Tanpa FK (preseden `saved_stations`/`user_subscriptions`): `users` ada di
 * koneksi lain dan `vehicles` bisa terhapus.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::connection('ev')->hasTable('odometer_checkpoints')) {
            Schema::connection('ev')->create('odometer_checkpoints', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->uuid('vehicle_id')->index();
                $table->double('km');
                $table->timestamp('captured_at');
                $table->string('source', 20)->default('manual'); // manual|photo|obd
                $table->string('note', 255)->nullable();
                $table->timestamps();

                $table->index(['user_id', 'vehicle_id', 'captured_at'], 'odometer_user_vehicle_time_index');
            });
        }
    }

    public function down(): void
    {
        Schema::connection('ev')->dropIfExists('odometer_checkpoints');
    }
};
