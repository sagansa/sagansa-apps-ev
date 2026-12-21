<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Plan trip yang pernah dieksekusi (tingkat C — penyimpanan permanen).
 * PK = plan_uuid dari planner-service; is_corridor = plan kanonik antar anchor.
 */
class TripPlan extends Model
{
    use HasUuids;

    protected $table = 'trip_plans';
    protected $primaryKey = 'plan_uuid';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $fillable = [
        'plan_uuid', 'user_id', 'origin_lat', 'origin_lon', 'dest_lat', 'dest_lon',
        'corridor_key', 'is_corridor', 'vehicle', 'planner_version', 'summary', 'response',
    ];

    protected $casts = [
        'summary' => 'array',
        'response' => 'array',
        'is_corridor' => 'boolean',
        'origin_lat' => 'float',
        'origin_lon' => 'float',
        'dest_lat' => 'float',
        'dest_lon' => 'float',
    ];
}
