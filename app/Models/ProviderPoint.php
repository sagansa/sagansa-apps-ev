<?php

namespace App\Models;

use App\Models\Concerns\UsesDefaultConnectionWhenTesting;
use Illuminate\Database\Eloquent\Model;

/**
 * Titik staging jalur generik provider fetch — satu tabel untuk semua
 * source (kolom `source`, spec 2026-12-04). Bentuk kolom pola
 * voltron_points; HVT pengguna pertama.
 */
class ProviderPoint extends Model
{
    use UsesDefaultConnectionWhenTesting;

    protected $connection = 'ev';
    protected $table = 'provider_points';

    protected $fillable = [
        'source', 'external_id', 'nama', 'alamat', 'kota', 'provinsi',
        'latitude', 'longitude', 'operator', 'status', 'jumlah_poin',
        'konektor', 'raw_payload', 'diambil_pada',
    ];

    protected $casts = [
        'konektor' => 'array',
        'raw_payload' => 'array',
        'diambil_pada' => 'datetime',
        'latitude' => 'float',
        'longitude' => 'float',
        'jumlah_poin' => 'integer',
    ];
}
