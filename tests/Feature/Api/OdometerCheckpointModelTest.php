<?php

namespace Tests\Feature\Api;

use App\Models\OdometerCheckpoint;
use App\Models\Vehicle;

class OdometerCheckpointModelTest extends ApiTestCase
{
    public function test_it_stores_a_checkpoint(): void
    {
        $vehicle = Vehicle::factory()->for($this->authUser)->create();

        $cp = OdometerCheckpoint::create([
            'user_id' => $this->authUser->id,
            'vehicle_id' => $vehicle->id,
            'km' => 12340.5,
            'captured_at' => '2026-12-11 08:00:00',
            'source' => 'manual',
        ]);

        $this->assertDatabaseHas('odometer_checkpoints', [
            'id' => $cp->id,
            'km' => 12340.5,
            'source' => 'manual',
        ]);
    }

    public function test_km_is_cast_to_float(): void
    {
        $vehicle = Vehicle::factory()->for($this->authUser)->create();

        $cp = OdometerCheckpoint::create([
            'user_id' => $this->authUser->id,
            'vehicle_id' => $vehicle->id,
            'km' => 100,
            'captured_at' => now(),
            'source' => 'manual',
        ]);

        $this->assertSame(100.0, $cp->fresh()->km);
    }
}
