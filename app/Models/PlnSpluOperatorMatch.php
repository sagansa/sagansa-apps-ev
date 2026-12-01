<?php

namespace App\Models;

use App\Models\Concerns\UsesDefaultConnectionWhenTesting;
use Illuminate\Database\Eloquent\Model;

class PlnSpluOperatorMatch extends Model
{
    use UsesDefaultConnectionWhenTesting;

    protected $connection = 'ev';

    protected $table = 'pln_splu_operator_matches';

    protected $fillable = [
        'pln_splu_external_id', 'charging_station_id', 'operator',
        'distance_m', 'similarity_pct',
    ];

    protected $casts = [
        'charging_station_id' => 'integer',
        'distance_m' => 'integer',
        'similarity_pct' => 'integer',
    ];
}
