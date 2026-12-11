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

    protected $casts = [
        'km' => 'float',
        'captured_at' => 'datetime',
    ];
}
