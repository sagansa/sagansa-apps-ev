<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Kapasitas efektif trip planner harus diambil dari KENDARANGAN user
 * (My EV) — bukan dari baterai default preset (mis. Ioniq 5 LR = 74 kWh) bila
 * request tidak override eksplisit.
 */
class TripPlannerBatteryTest extends TestCase
{
    use RefreshDatabase;

    private const VEHICLE = 'hyundai-ioniq5-lr';

    private array $origin = ['lat' => -6.2088, 'lon' => 106.8456];

    private array $destination = ['lat' => -7.2575, 'lon' => 112.7522];

    public function test_authenticated_user_plan_uses_their_vehicle_battery_when_no_override(): void
    {
        $user = User::factory()->create();
        Vehicle::factory()->create([
            'user_id' => $user->id,
            'battery_capacity_kwh' => 58.0,
        ]);

        Http::fake([
            '*/plan/quick' => Http::response([
                'status' => 'ok',
                'plan_uuid' => '88888888-8888-4888-8888-888888888888',
                'vehicle' => ['id' => self::VEHICLE, 'battery_kwh' => 58.0, 'max_dc_kw' => 200],
                'route' => ['distance_km' => 782.4, 'duration_min' => 588],
                'energy' => ['energy_kwh' => 98.1, 'arrival_soc' => 11.2],
            ]),
        ]);

        $resp = $this->actingAs($user, 'sanctum')->postJson('/api/v1/planner/quick', [
            'origin' => $this->origin,
            'destination' => $this->destination,
            'vehicle' => self::VEHICLE,
        ]);

        $resp->assertOk()->assertJsonPath('status', 'ok');

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/plan/quick')) {
                return false;
            }
            $sentBattery = data_get($request->data(), 'battery_kwh');

            return $sentBattery !== null && (float) $sentBattery === 58.0;
        });
    }

    public function test_explicit_battery_override_wins_over_user_vehicle(): void
    {
        $user = User::factory()->create();
        Vehicle::factory()->create([
            'user_id' => $user->id,
            'battery_capacity_kwh' => 58.0,
        ]);

        Http::fake([
            '*/plan/quick' => Http::response([
                'status' => 'ok',
                'plan_uuid' => '88888888-8888-4888-8888-888888888888',
                'vehicle' => ['id' => self::VEHICLE, 'battery_kwh' => 74.0, 'max_dc_kw' => 200],
            ]),
        ]);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/planner/quick', [
            'origin' => $this->origin,
            'destination' => $this->destination,
            'vehicle' => self::VEHICLE,
            'battery_kwh' => 74.0,
        ])->assertOk();

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/plan/quick')) {
                return false;
            }

            return (float) data_get($request->data(), 'battery_kwh') === 74.0;
        });
    }
}
