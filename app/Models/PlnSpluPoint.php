<?php

namespace App\Models;

use App\Models\Concerns\UsesDefaultConnectionWhenTesting;
use Illuminate\Database\Eloquent\Model;

class PlnSpluPoint extends Model
{
    use UsesDefaultConnectionWhenTesting;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $connection = 'ev';

    protected $table = 'pln_splu_points';

    protected $fillable = [
        'external_id', 'nama', 'alamat', 'kota', 'provinsi',
        'latitude', 'longitude', 'operator', 'operator_manual', 'status',
        'status_persetujuan', 'disetujui_pada', 'disetujui_oleh', 'catatan',
        'jumlah_poin', 'konektor', 'raw_payload', 'diambil_pada',
    ];

    protected $casts = [
        'konektor' => 'array',
        'raw_payload' => 'array',
        'diambil_pada' => 'datetime',
        'disetujui_pada' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
        'jumlah_poin' => 'integer',
    ];

    /** Operator efektif: hasil perbaikan manual UNKNOWN menimpa raw. */
    public function getOperatorEfektifAttribute(): string
    {
        return trim((string) ($this->operator_manual ?: $this->operator)) ?: 'UNKNOWN';
    }
}
