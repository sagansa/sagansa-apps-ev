<?php

namespace Tests\Unit;

use App\Services\PlnTariffService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PlnTariffServiceTest extends TestCase
{
    private array $cases;

    protected function setUp(): void
    {
        parent::setUp();
        $path = __DIR__.'/../../../docs/fixtures/pln_cost_cases.json';
        $this->cases = json_decode((string) file_get_contents($path), true);
        $this->assertNotEmpty($this->cases, 'fixture paritas tidak terbaca');
    }

    public function test_costs_match_shared_fixture(): void
    {
        $service = new PlnTariffService;

        foreach ($this->cases as $case) {
            $result = $service->computeHomeCost(
                $case['kwh'], $case['tariff'], $case['ppj'], $case['ppn'], $case['admin'], $case['discount']
            );

            $this->assertEqualsWithDelta($case['base'], $result['base_cost'], 0.01, $case['name'].' base');
            $this->assertEqualsWithDelta($case['street'], $result['street_lighting_tax'], 0.01, $case['name'].' ppj');
            $this->assertEqualsWithDelta($case['vat'], $result['value_added_tax'], 0.01, $case['name'].' ppn');
            $this->assertEqualsWithDelta($case['total'], $result['total_cost'], 0.01, $case['name'].' total');
        }
    }

    public function test_tariff_ids_match_mobile_seed(): void
    {
        $ids = array_column((new PlnTariffService)->tariffs(), 'id');

        foreach (['r1-900', 'r1-1300-2200', 'r2-3500-6600', 'r3-6600plus'] as $expected) {
            $this->assertContains($expected, $ids);
        }
    }

    public function test_unknown_tariff_returns_null(): void
    {
        $this->assertNull((new PlnTariffService)->find('tidak-ada'));
    }

    public function test_discount_matches_full_window(): void
    {
        $service = new PlnTariffService;

        $discount = $service->discountAmount(
            10.0,
            1000.0,
            Carbon::parse('2026-03-01 23:00:00', 'Asia/Jakarta'),
            Carbon::parse('2026-03-02 04:00:00', 'Asia/Jakarta'),
        );

        // Seluruh sesi di dalam jendela 22:00-05:00 → diskon penuh 30%.
        $this->assertEqualsWithDelta(3000.0, $discount, 0.01);
    }

    public function test_discount_is_zero_outside_window(): void
    {
        $service = new PlnTariffService;

        $discount = $service->discountAmount(
            10.0,
            1000.0,
            Carbon::parse('2026-03-01 10:00:00', 'Asia/Jakarta'),
            Carbon::parse('2026-03-01 12:00:00', 'Asia/Jakarta'),
        );

        $this->assertSame(0.0, $discount);
    }

    public function test_discount_prorates_real_home_session(): void
    {
        $service = new PlnTariffService;

        // Sesi nyata 23:16 → 09:01 (9 jam 45 menit); porsi jendela ≈ 58,8%.
        $discount = $service->discountAmount(
            51.09,
            1699.53,
            Carbon::parse('2026-03-01 23:16:00', 'Asia/Jakarta'),
            Carbon::parse('2026-03-02 09:01:00', 'Asia/Jakarta'),
        );

        $this->assertEqualsWithDelta(15317.0, $discount, 50.0);
    }
}
