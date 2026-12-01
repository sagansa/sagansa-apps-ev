<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alias penyamaan ejaan provider (spec kurasi 2026-12-01, Task B):
 * 'istarva power' → 'Starvo' dst. Dipakai hydration pln_splu (operator
 * efektif di-mapping sebelum resolusi provider), grouping operator-data,
 * dan operator-approve (approve alias = approve provider kanonik).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::connection('ev')->create('provider_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('alias', 120)->unique();
            $table->string('provider_name', 120)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::connection('ev')->dropIfExists('provider_aliases');
    }
};
