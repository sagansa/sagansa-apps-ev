<?php

namespace Tests\Feature\Api;

use App\Models\OdometerCheckpoint;
use App\Models\Vehicle;

class OdometerCheckpointTest extends ApiTestCase
{
    public function test_it_creates_a_checkpoint(): void
    {
        $vehicle = Vehicle::factory()->for($this->authUser)->create();

        $response = $this->postJson('/api/v1/odometer-checkpoints', [
            'vehicle_id' => $vehicle->id,
            'km' => 15000.0,
            'captured_at' => '2026-12-11T08:00:00+07:00',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.km', 15000)
            ->assertJsonPath('data.source', 'manual');
    }

    public function test_it_rejects_other_users_vehicle(): void
    {
        $other = \App\Models\User::factory()->create();
        $vehicle = Vehicle::factory()->for($other)->create();

        $this->postJson('/api/v1/odometer-checkpoints', [
            'vehicle_id' => $vehicle->id,
            'km' => 100,
        ])->assertStatus(422);
    }

    public function test_it_lists_checkpoints_newest_first(): void
    {
        $vehicle = Vehicle::factory()->for($this->authUser)->create();
        foreach ([1000, 1200] as $i => $km) {
            OdometerCheckpoint::create([
                'user_id' => $this->authUser->id,
                'vehicle_id' => $vehicle->id,
                'km' => $km,
                'captured_at' => '2026-12-0'.($i + 1).' 08:00:00',
                'source' => 'manual',
            ]);
        }

        $response = $this->getJson('/api/v1/odometer-checkpoints?vehicle_id='.$vehicle->id);

        $response->assertOk();
        $this->assertEquals(1200.0, $response->json('data.0.km'));
    }

    public function test_saving_session_with_km_creates_checkpoint(): void
    {
        $vehicle = Vehicle::factory()->for($this->authUser)->create();

        // Checkpoint otomatis hanya bila user opting-in mode jarak-checkpoint.
        \App\Models\UserEnergyProfile::create([
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r1-1300-2200',
            'ppj_rate' => 0.0,
            'use_checkpoint_distance' => true,
        ]);

        $this->postJson('/api/v1/charging-sessions', [
            'vehicle_id' => $vehicle->id,
            'station_name' => 'SPKLU Uji',
            'date' => '2026-12-10',
            'km_now' => 20000.0,
        ])->assertStatus(201);

        $this->assertDatabaseHas('odometer_checkpoints', [
            'user_id' => $this->authUser->id,
            'vehicle_id' => $vehicle->id,
            'km' => 20000.0,
            'source' => 'manual',
        ]);
    }
}
