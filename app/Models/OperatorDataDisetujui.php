<?php

namespace App\Models;

use App\Models\Concerns\UsesDefaultConnectionWhenTesting;
use Illuminate\Database\Eloquent\Model;

/**
 * Operator fetch yang datanya DISETUJUI menggantikan kembaran pln_splu.
 * Baris di sini = toggle ON; exclusion serving aktif untuk operator tsb.
 */
class OperatorDataDisetujui extends Model
{
    use UsesDefaultConnectionWhenTesting;

    protected $connection = 'ev';

    protected $table = 'operator_data_disetujui';

    protected $fillable = ['operator_name', 'disetujui_pada'];

    protected $casts = ['disetujui_pada' => 'datetime'];
}
