<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TripPlannerAlternativeTest extends TestCase
{
    use RefreshDatabase;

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
}
