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
    ];

    protected $casts = [
        'ppj_rate' => 'float',
    ];

    public static function forUser(int $userId): ?self
    {
        return static::where('user_id', $userId)->first();
    }
}
