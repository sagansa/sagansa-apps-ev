<?php

namespace Tests\Feature;

use App\Models\TripPlan;
use App\Models\User;
use App\Support\TripPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Gerbang config-driven Trip Planner (keputusan 2026-12-07): require_auth
 * membatasi perhitungan ke user login; daily_limit membatasi frekuensi.
 * Default keduanya MATI (masa analitik) — tes ini memastikan gerbang bekerja
 * tepat bila diaktifkan via env TRIP_PLANNER_REQUIRE_AUTH / DAILY_LIMIT.
 */
class TripPlannerGateTest extends TestCase
{
    use RefreshDatabase;

    private const VEHICLE = 'hyundai-ioniq5-lr';

    private array $origin = ['lat' => -6.2088, 'lon' => 106.8456];

    private array $destination = ['lat' => -7.2575, 'lon' => 112.7522];

    private function warmCache(): void
    {
        Cache::put(
            TripPlanner::exactCacheKey($this->origin, $this->destination, self::VEHICLE, []),
            ['status' => 'ok', 'plan_uuid' => '88888888-8888-4888-8888-888888888888',
             'route' => ['distance_km' => 782.4], 'energy' => ['arrival_soc' => 11.2]],
            60,
        );
    }

    private function postQuick(): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/planner/quick', [
            'origin' => ['lat' => $this->origin['lat'], 'lon' => $this->origin['lon']],
            'destination' => ['lat' => $this->destination['lat'], 'lon' => $this->destination['lon']],
            'vehicle' => self::VEHICLE,
        ]);
    }

    public function test_default_is_open_for_guests(): void
    {
        $this->warmCache();

        $this->postQuick()->assertOk()->assertJsonPath('status', 'ok');
    }

    public function test_require_auth_rejects_guests_with_login_required(): void
    {
        config(['services.trip_planner.require_auth' => true]);
        $this->warmCache();

        $this->postQuick()
            ->assertStatus(401)
            ->assertJsonPath('message', 'login_required');
    }

    public function test_require_auth_allows_authenticated_user(): void
    {
        config(['services.trip_planner.require_auth' => true]);
        $user = User::factory()->create();
        $this->warmCache();

        $this->actingAs($user, 'sanctum')
            ->postQuick()
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }

    public function test_daily_limit_blocks_after_quota(): void
    {
        config(['services.trip_planner.daily_limit' => 1]);
        $user = User::factory()->create();

        TripPlan::query()->create([
            'plan_uuid' => '99999999-9999-4999-8999-999999999999',
            'user_id' => $user->id,
            'origin_lat' => -6.2, 'origin_lon' => 106.8, 'dest_lat' => -7.25, 'dest_lon' => 112.75,
            'vehicle' => self::VEHICLE, 'summary' => [], 'response' => [],
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->warmCache();

        $this->actingAs($user, 'sanctum')
            ->postQuick()
            ->assertStatus(429)
            ->assertJsonPath('message', 'daily_limit_reached');
    }
}
