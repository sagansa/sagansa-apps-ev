<?php

namespace Tests\Feature\Api;

use App\Models\Charge;
use App\Models\OdometerCheckpoint;
use App\Models\Vehicle;
use Illuminate\Support\Facades\DB;

class ChargingAnalyticsTest extends ApiTestCase
{
    public function test_distance_comes_from_checkpoints(): void
    {
        $vehicle = Vehicle::factory()->for($this->authUser)->create();

        // Jarak dari checkpoint hanya berlaku bila user opting-in. Default
        // tetap memakai delta sesi (lihat FaseAIsolationTest).
        \App\Models\UserEnergyProfile::create([
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r1-1300-2200',
            'ppj_rate' => 0.0,
            'use_checkpoint_distance' => true,
        ]);

        Charge::create([
            'user_id' => $this->authUser->id,
            'vehicle_id' => $vehicle->id,
            'date' => '2026-12-01',
            'kWh' => 20,
            'total_cost' => 50000,
        ]);

        OdometerCheckpoint::create([
            'user_id' => $this->authUser->id, 'vehicle_id' => $vehicle->id,
            'km' => 1000, 'captured_at' => '2026-12-01 08:00:00', 'source' => 'manual',
        ]);
        OdometerCheckpoint::create([
            'user_id' => $this->authUser->id, 'vehicle_id' => $vehicle->id,
            'km' => 1250, 'captured_at' => '2026-12-05 08:00:00', 'source' => 'manual',
        ]);

        $response = $this->getJson('/api/v1/charging-sessions/analytics?vehicle_id='.$vehicle->id.'&date_from=2026-12-01&date_to=2026-12-31');

        $response->assertOk()
            ->assertJsonPath('data.distance_source', 'checkpoint')
            ->assertJsonPath('data.total_distance_km', 250);
    }

    public function test_without_checkpoints_distance_source_is_none(): void
    {
        Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-01',
            'kWh' => 20,
            'total_cost' => 50000,
        ]);

        $response = $this->getJson('/api/v1/charging-sessions/analytics?date_from=2026-12-01&date_to=2026-12-31');

        $response->assertOk()
            ->assertJsonPath('data.distance_source', 'none')
            ->assertJsonPath('data.cost_per_km', 0);
    }

    public function test_analytics_reads_cost_source_from_meta_table(): void
    {
        Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-01',
            'kWh' => 10,
            'total_cost' => 0,
            'cost_source' => 'free',
        ]);

        $connection = DB::connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        $response = $this->getJson('/api/v1/charging-sessions/analytics');
        $chargeQueries = collect($connection->getQueryLog())
            ->pluck('query')
            ->map(static fn (string $sql) => strtolower(str_replace(['"', '`'], '', $sql)))
            ->filter(static fn (string $sql) => str_contains($sql, 'from charges'));

        $connection->disableQueryLog();

        $this->assertNotEmpty($chargeQueries);
        $this->assertStringNotContainsString('cost_source', $chargeQueries->implode("\n"));
        $response
            ->assertOk()
            ->assertJsonPath('data.total_sessions', 1)
            ->assertJsonPath('data.total_energy_kwh', 10)
            ->assertJsonPath('data.sessions_missing_cost', 0);
    }

    public function test_it_counts_sessions_missing_energy_and_cost(): void
    {
        Charge::create([
            'user_id' => $this->authUser->id, 'date' => '2026-12-01', 'kWh' => 10, 'total_cost' => 1000,
        ]);
        Charge::create([
            'user_id' => $this->authUser->id, 'date' => '2026-12-02',
        ]);

        $response = $this->getJson('/api/v1/charging-sessions/analytics?date_from=2026-12-01&date_to=2026-12-31');

        $response->assertOk()
            ->assertJsonPath('data.sessions_missing_kwh', 1)
            ->assertJsonPath('data.sessions_missing_cost', 1);
    }
}
