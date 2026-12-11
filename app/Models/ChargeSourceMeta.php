<?php

namespace App\Models;

use App\Models\Concerns\UsesDefaultConnectionWhenTesting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class ChargeSourceMeta extends Model
{
    use UsesDefaultConnectionWhenTesting;

    protected $connection = 'ev';

    protected $table = 'charge_source_meta';

    protected $fillable = [
        'charge_id',
        'cost_source',
        'kwh_source',
        'date_source',
        'discount_amount',
        'billable_kwh',
        'tariff_per_kwh',
        'payment_method',
        'power_kw',
        'external_refs',
        'primary_ref',
        'tariff_id',
    ];

    protected $casts = [
        'external_refs' => 'array',
        'discount_amount' => 'float',
        'billable_kwh' => 'float',
        'tariff_per_kwh' => 'float',
        'power_kw' => 'float',
    ];

    /**
     * Apakah tabel meta sudah ada.
     *
     * Guard ini memungkinkan kode di-deploy SEBELUM migrasi dijalankan — pola
     * sama dengan `ProviderAlias` & `SpkluServing`. Tanpa guard, query ke tabel
     * yang belum ada menjatuhkan halaman sesi charging di produksi.
     */
    public static function tableExists(): bool
    {
        return Schema::connection('ev')->hasTable('charge_source_meta');
    }

    public function charge(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Charge::class, 'charge_id');
    }
}