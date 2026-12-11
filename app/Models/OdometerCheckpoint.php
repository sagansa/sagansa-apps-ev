<?php

namespace App\Models;

use App\Models\Concerns\UsesDefaultConnectionWhenTesting;
use Illuminate\Database\Eloquent\Model;

class OdometerCheckpoint extends Model
{
    use UsesDefaultConnectionWhenTesting;

    protected $connection = 'ev';

    protected $fillable = [
        'user_id',
        'vehicle_id',
        'km',
        'captured_at',
        'source',
        'note',
    ];

    /**
     * Guard deploy-sebelum-migrasi: pola sama dengan `ProviderAlias`.
     * Tanpa ini, query ke tabel yang belum ada menjatuhkan halaman sesi.
     */
    public static function tableExists(): bool
    {
        return \Illuminate\Support\Facades\Schema::connection('ev')
            ->hasTable('odometer_checkpoints');
    }

    protected $casts = [
        'km' => 'float',
        'captured_at' => 'datetime',
    ];
}
