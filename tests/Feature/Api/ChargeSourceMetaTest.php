<?php

namespace Tests\Feature\Api;

use App\Models\Charge;

/**
 * Kolom sumber TIDAK boleh menambah kolom ke tabel `charges` — tabel itu besar
 * dan `ALTER TABLE` mengunci penulisan saat produksi.
 */
class ChargeSourceMetaTest extends ApiTestCase
{
    public function test_charges_table_has_no_new_source_columns(): void
    {
        // Kolom-kolom ini WAJIB tidak ada di `charges`.
        foreach ([
            'cost_source', 'kwh_source', 'date_source', 'discount_amount',
            'billable_kwh', 'tariff_per_kwh', 'payment_method', 'power_kw',
            'external_refs', 'primary_ref',
        ] as $column) {
            $this->assertFalse(
                \Illuminate\Support\Facades\Schema::connection('ev')->hasColumn('charges', $column),
                "charges.$column tidak boleh ada — harus di charge_source_meta"
            );
        }
    }

    public function test_meta_table_exists(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Schema::connection('ev')->hasTable('charge_source_meta')
        );
    }

    public function test_source_accessors_read_from_meta(): void
    {
        $charge = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-01',
            'kWh' => 10,
        ]);

        $charge->sourceMeta()->create([
            'cost_source' => 'computed',
            'kwh_source' => 'measured',
            'date_source' => 'stated',
        ]);

        $fresh = $charge->fresh();
        $this->assertSame('computed', $fresh->cost_source);
        $this->assertSame('measured', $fresh->kwh_source);
        $this->assertSame('stated', $fresh->date_source);
    }

    public function test_source_accessors_default_to_unknown_without_meta(): void
    {
        $charge = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-01',
            'kWh' => 10,
        ]);

        $this->assertNull($charge->fresh()->cost_source);
        $this->assertNull($charge->fresh()->kwh_source);
    }

    public function test_saving_source_meta_via_virtual_setter(): void
    {
        $charge = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-01',
            'kWh' => 10,
        ]);

        $charge->cost_source = 'receipt';
        $charge->kwh_source = 'measured';
        $charge->save();

        $this->assertSame('receipt', $charge->fresh()->cost_source);
    }
}