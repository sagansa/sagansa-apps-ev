<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * DIBATALKAN — sengaja no-op.
 *
 * Rencana awal: menambah 10 kolom sumber ke `charges`. Dibatalkan karena
 * `charges` adalah tabel besar dan `ALTER TABLE` menguncinya saat deploy
 * produksi — sementara belum ada staging untuk memverifikasi durasinya.
 *
 * Penggantinya: `database/migrations/2026_12_11_100000_create_charge_source_meta_table.php`
 * (tabel terpisah — `CREATE TABLE` saja, nol lock pada `charges`).
 *
 * Migrasi ini dipertahankan (bukan dihapus) agar environment yang SUDAH
 * menjalankannya tidak mencoba menjalankan ulang. Bila environment tersebut
 * masih punya kolom sisa, kolom itu tidak berbahaya: accessor virtual di model
 * `Charge` membaca dari `charge_source_meta`, dan `$fillable` tidak lagi
 * memuatnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        // no-op dengan sengaja
    }

    public function down(): void
    {
        // no-op dengan sengaja
    }
};
