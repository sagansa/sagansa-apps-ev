<?php

namespace Tests\Feature;

use App\Models\TripPlan;
use App\Support\TripPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TripPlannerAlternativeTest extends TestCase
{
    use RefreshDatabase;

    private array $origin = ['lat' => -6.2088, 'lon' => 106.8456];

    private array $destination = ['lat' => -7.2575, 'lon' => 112.7522];

    private array $via = ['lat' => -6.5, 'lon' => 107.5, 'name' => 'Alt'];

    public function test_alternative_is_proxied_without_cache(): void
    {
        config(['services.trip_planner.enabled' => true]);
        Http::fake([
            '*/plan/alternative' => Http::response([
                'status' => 'ok',
                'alternatives' => [['name' => 'Alt', 'drive_min' => 8, 'feasible' => true]],
                'recommended_charger_id' => '1',
                'plan' => ['status' => 'ok'],
                'warning' => null,
            ], 200),
        ]);

        $resp = $this->postJson('/api/v1/planner/alternative', [
            'current' => ['lat' => -6.9, 'lon' => 109.1, 'soc' => 18],
            'failed' => ['lat' => -6.9, 'lon' => 109.1],
            'destination' => ['lat' => -7.25, 'lon' => 112.75],
            'vehicle' => 'hyundai-ioniq5-lr',
        ]);

        $resp->assertOk()->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.alternatives.0.name', 'Alt');
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/plan/alternative'));
    }

    public function test_alternative_returns_503_when_planner_down(): void
    {
        config(['services.trip_planner.enabled' => true]);
        Http::fake(['*/plan/alternative' => Http::response('down', 500)]);

        $this->postJson('/api/v1/planner/alternative', [
            'current' => ['lat' => -6.9, 'lon' => 109.1],
            'failed' => ['lat' => -6.9, 'lon' => 109.1],
            'destination' => ['lat' => -7.25, 'lon' => 112.75],
        ])->assertStatus(503)->assertJsonPath('status', 'error');
    }

    public function test_alternative_strips_explicit_nulls_before_forwarding(): void
    {
        config(['services.trip_planner.enabled' => true]);
        Http::fake(['*/plan/alternative' => Http::response([
            'status' => 'ok', 'alternatives' => [], 'recommended_charger_id' => null,
            'plan' => null, 'warning' => null,
        ], 200)]);

        $this->postJson('/api/v1/planner/alternative', [
            'current' => ['lat' => -6.9, 'lon' => 109.1, 'soc' => 18],
            'failed' => ['lat' => -6.9, 'lon' => 109.1],
            'destination' => ['lat' => -7.25, 'lon' => 112.75],
            // Mobile bisa mengirim semua field opsional eksplisit null.
            'vehicle' => null,
            'arrival_soc_floor' => null,
            'search_radius_km' => null,
            'include_exit_toll' => null,
        ])->assertOk();

        Http::assertSent(function ($request) {
            if (! str_ends_with($request->url(), '/plan/alternative')) {
                return false;
            }
            $data = $request->data();
            foreach (['vehicle', 'arrival_soc_floor', 'search_radius_km', 'include_exit_toll'] as $key) {
                if (array_key_exists($key, $data)) {
                    return false;
                }
            }

            return true;
        });
    }

    public function test_alternative_validation_rejects_bad_input(): void
    {
        config(['services.trip_planner.enabled' => true]);
        Http::fake();

        $base = [
            'current' => ['lat' => -6.9, 'lon' => 109.1],
            'failed' => ['lat' => -6.9, 'lon' => 109.1],
            'destination' => ['lat' => -7.25, 'lon' => 112.75],
        ];

        $this->postJson('/api/v1/planner/alternative',
            array_merge($base, ['search_radius_km' => 100]))
            ->assertStatus(422)->assertJsonValidationErrors('search_radius_km');

        $this->postJson('/api/v1/planner/alternative',
            array_merge($base, ['current' => ['lon' => 109.1]]))
            ->assertStatus(422)->assertJsonValidationErrors('current.lat');

        Http::assertNothingSent();
    }

    public function test_quick_forwards_via(): void
    {
        config(['services.trip_planner.enabled' => true]);
        Http::fake([
            '*/plan/quick' => Http::response([
                'status' => 'ok', 'plan_uuid' => '11111111-1111-4111-8111-111111111111',
                'route' => ['distance_km' => 10], 'energy' => ['arrival_soc' => 20],
                'stops' => ['list' => []],
            ], 200),
        ]);

        $this->postJson('/api/v1/planner/quick', [
            'origin' => ['lat' => -6.2, 'lon' => 106.8],
            'destination' => ['lat' => -6.9, 'lon' => 109.1],
            'via' => ['lat' => -6.5, 'lon' => 107.5, 'name' => 'Alt'],
        ])->assertOk();

        Http::assertSent(fn ($request) => $request['via']['name'] === 'Alt');
    }

    public function test_quick_via_requires_coordinates_when_present(): void
    {
        config(['services.trip_planner.enabled' => true]);
        Http::fake();

        $base = [
            'origin' => ['lat' => -6.2, 'lon' => 106.8],
            'destination' => ['lat' => -6.9, 'lon' => 109.1],
        ];

        $this->postJson('/api/v1/planner/quick',
            array_merge($base, ['via' => ['name' => 'Alt']]))
            ->assertStatus(422)->assertJsonValidationErrors(['via.lat', 'via.lon']);

        $this->postJson('/api/v1/planner/quick',
            array_merge($base, ['via' => 'Alt']))
            ->assertStatus(422)->assertJsonValidationErrors('via');

        Http::assertNothingSent();
    }

    public function test_quick_via_skips_exact_cache_and_corridor_persistence(): void
    {
        config(['services.trip_planner.enabled' => true]);
        Cache::flush();
        $uuid = '99999999-9999-4999-8999-999999999999';
        Http::fake(['*/plan/quick' => Http::response([
            'status' => 'ok', 'plan_uuid' => $uuid,
            'route' => ['distance_km' => 782.4, 'duration_min' => 588],
            'energy' => ['arrival_soc' => 11.2, 'energy_kwh' => 98.1],
            'stops' => ['list' => []],
        ], 200)]);

        $this->postJson('/api/v1/planner/quick', [
            'origin' => $this->origin,
            'destination' => $this->destination,
            'vehicle' => 'hyundai-ioniq5-lr',
            'via' => $this->via,
        ])->assertOk()->assertJsonPath('status', 'ok');

        $plan = TripPlan::query()->findOrFail($uuid);
        $this->assertNull($plan->corridor_key, 'plan via tidak boleh ber-corridor_key');

        // Exact cache rute via tidak boleh ditulis (rute unik & segar).
        $key = TripPlanner::exactCacheKey($this->origin, $this->destination,
            'hyundai-ioniq5-lr', ['vehicle' => 'hyundai-ioniq5-lr', 'via' => $this->via]);
        $this->assertNull(Cache::get($key));
    }

    public function test_quick_via_does_not_use_db_failover(): void
    {
        config(['services.trip_planner.enabled' => true]);
        Cache::flush();

        $corridor = TripPlanner::corridorKey($this->origin, $this->destination,
            'hyundai-ioniq5-lr', null);
        $this->assertNotNull($corridor);

        TripPlan::query()->create([
            'plan_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'origin_lat' => $this->origin['lat'], 'origin_lon' => $this->origin['lon'],
            'dest_lat' => $this->destination['lat'], 'dest_lon' => $this->destination['lon'],
            'corridor_key' => $corridor, 'is_corridor' => true,
            'vehicle' => 'hyundai-ioniq5-lr', 'summary' => [],
            'response' => ['status' => 'ok', 'plan_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa'],
        ]);

        Http::fake(['*/plan/quick' => Http::response('down', 500)]);

        $this->postJson('/api/v1/planner/quick', [
            'origin' => $this->origin,
            'destination' => $this->destination,
            'vehicle' => 'hyundai-ioniq5-lr',
            'via' => $this->via,
        ])->assertStatus(503)->assertJsonPath('status', 'error')
            ->assertJsonMissingPath('data.source');
    }

    /** Failover DB hanya melayani plan dgn versi logika planner yang aktif. */
    public function test_quick_failover_only_serves_current_planner_version(): void
    {
        config(['services.trip_planner.enabled' => true]);
        Cache::flush();

        $corridor = TripPlanner::corridorKey($this->origin, $this->destination,
            'hyundai-ioniq5-lr', null);
        $this->assertNotNull($corridor);

        // Plan versi LAMA (mis. pra-toll-max, rute bisa non-tol) — tidak boleh
        // disajikan sebagai failover seolah hasil segar.
        TripPlan::query()->create([
            'plan_uuid' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb',
            'origin_lat' => $this->origin['lat'], 'origin_lon' => $this->origin['lon'],
            'dest_lat' => $this->destination['lat'], 'dest_lon' => $this->destination['lon'],
            'corridor_key' => $corridor, 'is_corridor' => true,
            'vehicle' => 'hyundai-ioniq5-lr',
            'planner_version' => '2026-12-11-toll-first', 'summary' => [],
            'response' => ['status' => 'ok', 'plan_uuid' => 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'],
        ]);

        Http::fake(['*/plan/quick' => Http::response('down', 500)]);

        $this->postJson('/api/v1/planner/quick', [
            'origin' => $this->origin,
            'destination' => $this->destination,
            'vehicle' => 'hyundai-ioniq5-lr',
        ])->assertStatus(503)->assertJsonPath('status', 'error');
    }

    public function test_quick_failover_serves_current_version_plan_with_note(): void
    {
        config(['services.trip_planner.enabled' => true]);
        Cache::flush();

        $corridor = TripPlanner::corridorKey($this->origin, $this->destination,
            'hyundai-ioniq5-lr', null);
        $uuid = 'cccccccc-cccc-4ccc-8ccc-cccccccccccc';

        TripPlan::query()->create([
            'plan_uuid' => $uuid,
            'origin_lat' => $this->origin['lat'], 'origin_lon' => $this->origin['lon'],
            'dest_lat' => $this->destination['lat'], 'dest_lon' => $this->destination['lon'],
            'corridor_key' => $corridor, 'is_corridor' => true,
            'vehicle' => 'hyundai-ioniq5-lr',
            'planner_version' => TripPlanner::PLANNER_VERSION, 'summary' => [],
            'response' => ['status' => 'ok', 'plan_uuid' => $uuid,
                'route' => ['distance_km' => 765.1]],
        ]);

        Http::fake(['*/plan/quick' => Http::response('down', 500)]);

        $this->postJson('/api/v1/planner/quick', [
            'origin' => $this->origin,
            'destination' => $this->destination,
            'vehicle' => 'hyundai-ioniq5-lr',
        ])->assertOk()->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.source', 'db_fallback')
            ->assertJsonPath('data.plan_uuid', $uuid)
            ->assertJsonPath('data._note', fn ($note) => $note !== null);
    }
}
