<?php

namespace Tests\Feature\Api;

use App\Models\Charge;
use App\Models\ChargeSourceMeta;
use Illuminate\Support\Facades\Schema;

class ChargeSourceColumnsTest extends ApiTestCase
{
    public function test_charges_table_has_no_source_columns(): void
    {
        // Kolom sumber HARUS tidak ada di `charges` — sudah dipindah ke tabel meta.
        foreach ([
            'cost_source', 'kwh_source', 'date_source', 'discount_amount',
            'billable_kwh', 'tariff_per_kwh', 'payment_method', 'power_kw',
            'external_refs', 'primary_ref',
        ] as $column) {
            $this->assertFalse(
                Schema::connection('ev')->hasColumn('charges', $column),
                "charges.$column tidak boleh ada — harus di charge_source_meta"
            );
        }
    }

    public function test_meta_table_has_source_columns(): void
    {
        foreach ([
            'charge_id', 'cost_source', 'kwh_source', 'date_source',
            'discount_amount', 'billable_kwh', 'tariff_per_kwh', 'payment_method',
            'power_kw', 'external_refs', 'primary_ref', 'tariff_id',
        ] as $column) {
            $this->assertTrue(
                Schema::connection('ev')->hasColumn('charge_source_meta', $column),
                "charge_source_meta.$column harus ada"
            );
        }
    }

    public function test_source_accessors_work_via_meta_table(): void
    {
        $charge = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-01',
            'kWh' => 10,
            'cost_source' => 'receipt',
            'kwh_source' => 'measured',
            'date_source' => 'stated',
        ]);

        $this->assertSame('receipt', $charge->fresh()->cost_source);
        $this->assertSame('measured', $charge->fresh()->kwh_source);
        $this->assertSame('stated', $charge->fresh()->date_source);
    }

    public function test_meta_created_only_when_source_fields_present(): void
    {
        // Sesi tanpa field sumber TIDAK membuat baris meta — menghindari satu
        // baris sia-sia per sesi.
        $plain = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-01',
            'kWh' => 10,
        ]);
        $this->assertNull(ChargeSourceMeta::where('charge_id', $plain->id)->first());

        // Sesi dengan field sumber membuat baris meta.
        $withSource = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-02',
            'kWh' => 10,
            'cost_source' => 'receipt',
        ]);

        $meta = ChargeSourceMeta::where('charge_id', $withSource->id)->first();
        $this->assertNotNull($meta);
        $this->assertSame($withSource->id, $meta->charge_id);
        $this->assertSame('receipt', $meta->cost_source);
    }

    public function test_accessors_return_null_without_meta(): void
    {
        $charge = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-03',
        ]);

        // Tanpa baris meta, accessor mengembalikan null
        $this->assertNull($charge->fresh()->cost_source);
        $this->assertNull($charge->fresh()->kwh_source);
        $this->assertNull($charge->fresh()->date_source);
    }
}