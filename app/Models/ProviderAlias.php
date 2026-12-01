<?php

namespace App\Models;

use App\Models\Concerns\UsesDefaultConnectionWhenTesting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Alias penyamaan ejaan provider — kunci `alias` (ejaan varian) menunjuk
 * nama resmi `provider_name`. Lookup hydration/grouping/approve
 * case-insensitive (huruf besar-kecil ejaan tidak boleh memecah provider).
 */
class ProviderAlias extends Model
{
    use UsesDefaultConnectionWhenTesting;

    protected $connection = 'ev';

    protected $table = 'provider_aliases';

    protected $fillable = ['alias', 'provider_name'];

    /**
     * Peta alias ternormalisasi (kunci lowercase-trim) → nama resmi, satu
     * query per hydrate/request. Guard hasTable: deploy sebelum migrasi
     * tidak boleh merobohkan hydration (presedensi operator_data_disetujui).
     *
     * @return array<string, string>
     */
    public static function petaAlias(): array
    {
        if (! Schema::connection('ev')->hasTable('provider_aliases')) {
            return [];
        }

        $peta = [];
        foreach (static::query()->pluck('provider_name', 'alias') as $alias => $namaResmi) {
            $kunci = mb_strtolower(trim((string) $alias));
            $resmi = trim((string) $namaResmi);
            if ($kunci !== '' && $resmi !== '') {
                $peta[$kunci] = $resmi;
            }
        }

        return $peta;
    }

    /**
     * Mapping alias → nama resmi (case-insensitive, trim). Tanpa alias yang
     * cocok → operator apa adanya.
     *
     * @param  array<string, string>  $peta  hasil petaAlias()
     */
    public static function resolveName(array $peta, string $operator): string
    {
        $kunci = mb_strtolower(trim($operator));
        if ($kunci === '') {
            return $operator;
        }

        return $peta[$kunci] ?? $operator;
    }
}
