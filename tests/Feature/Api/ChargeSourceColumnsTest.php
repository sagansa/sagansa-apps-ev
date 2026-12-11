<?php

namespace Tests\Feature\Api;

use App\Models\Charge;
use Illuminate\Support\Facades\Schema;

class ChargeSourceColumnsTest extends ApiTestCase
{
    public function test_charges_has_logging_source_columns(): void
    {
        foreach ([
            'discount_amount', 'cost_source', 'kwh_source', 'external_refs',
            'primary_ref', 'date_source', 'billable_kwh', 'tariff_per_kwh',
            'payment_method', 'power_kw',
        ] as $column) {
            $this->assertTrue(
                Schema::connection('ev')->hasColumn('charges', $column),
                "charges.$column harus ada"
            );
        }
    }

    public function test_kwh_source_backfilled_from_is_kwh_measured(): void
    {
        $measured = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-01',
            'kWh' => 10,
            'is_kwh_measured' => true,
        ]);

        $estimated = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-02',
            'kWh' => 10,
            'is_kwh_measured' => false,
        ]);

        $this->assertSame('measured', $measured->fresh()->kwh_source);
        $this->assertSame('soc_estimate', $estimated->fresh()->kwh_source);
    }

    public function test_defaults_are_conservative(): void
    {
        $charge = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-03',
        ]);

        $this->assertSame('unknown', $charge->fresh()->cost_source);
        $this->assertSame('unknown', $charge->fresh()->kwh_source);
        $this->assertSame('stated', $charge->fresh()->date_source);
    }
}
