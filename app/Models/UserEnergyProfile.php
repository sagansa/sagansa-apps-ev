<?php

namespace App\Models;

use App\Models\Concerns\UsesDefaultConnectionWhenTesting;
use Illuminate\Database\Eloquent\Model;

class UserEnergyProfile extends Model
{
    use UsesDefaultConnectionWhenTesting;

    protected $connection = 'ev';

    protected $table = 'user_energy_profiles';

    protected $fillable = [
        'user_id',
        'default_tariff_id',
        'ppj_rate',
        'use_checkpoint_distance',
    ];

    protected $casts = [
        'ppj_rate' => 'float',
        'use_checkpoint_distance' => 'boolean',
    ];

    public static function tableExists(): bool
    {
        return \Illuminate\Support\Facades\Schema::connection('ev')
            ->hasTable('user_energy_profiles');
    }

    public static function forUser(int $userId): ?self
    {
        if (! static::tableExists()) {
            return null;
        }

        return static::where('user_id', $userId)->first();
    }

    /**
     * Apakah user memilih jarak dihitung dari checkpoint odometer.
     * Default false — profil belum ada berarti opted-out, sehingga angka
     * jarak existing user tidak berubah.
     */
    public static function useCheckpointDistance(int $userId): bool
    {
        return (bool) (static::forUser($userId)?->use_checkpoint_distance);
    }
}
