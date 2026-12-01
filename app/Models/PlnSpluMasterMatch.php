<?php

namespace App\Models;

use App\Models\Concerns\UsesDefaultConnectionWhenTesting;
use Illuminate\Database\Eloquent\Model;

class PlnSpluMasterMatch extends Model
{
    use UsesDefaultConnectionWhenTesting;

    protected $connection = 'ev';

    protected $table = 'pln_splu_master_matches';

    protected $fillable = [
        'pln_splu_external_id', 'master_station_id',
        'distance_m', 'similarity_pct',
    ];

    protected $casts = [
        'master_station_id' => 'integer',
        'distance_m' => 'integer',
        'similarity_pct' => 'integer',
    ];
}
