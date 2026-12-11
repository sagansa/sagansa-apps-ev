<?php

namespace Tests\Feature\Api;

use App\Models\ChargerLocation;
use App\Models\UserEnergyProfile;
use App\Models\Vehicle;

class HomeChargingCostTest extends ApiTestCase
{
    private function homeLocation(): ChargerLocation
    {
        return ChargerLocation::create([
            'name' => 'Rumah',
            'address' => 'Jl. Contoh',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'location_on' => 2,
            'status' => 1,
            'user_id' => $this->authUser->id,
            'data_source' => 'user_custom',
            'verification_status' => 'user_custom',
        ]);
    }

    public function test_home_session_without_cost_is_computed(): void
    {
        $vehicle = Vehicle::factory()->for($this->authUser)->create();
        UserEnergyProfile::create([
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r1-1300-2200',
            'ppj_rate' => 0.0,
        ]);

        $response = $this->postJson('/api/v1/charging-sessions', [
            'vehicle_id' => $vehicle->id,
            'charger_location_id' => $this->homeLocation()->id,
            'date' => '2026-12-10',
            'kwh' => 10.0,
        ]);

        // 10 kWh x 1.444,70 = Rp14.447
        $response->assertStatus(201)
            ->assertJsonPath('data.cost_source', 'computed');
        $this->assertEqualsWithDelta(14447.0, $response->json('data.total_cost'), 1.0);
    }

    public function test_user_supplied_cost_is_never_overwritten(): void
    {
        UserEnergyProfile::create([
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r1-1300-2200',
            'ppj_rate' => 0.0,
        ]);

        $response = $this->postJson('/api/v1/charging-sessions', [
            'charger_location_id' => $this->homeLocation()->id,
            'date' => '2026-12-10',
            'kwh' => 10.0,
            'total_cost' => 50000,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.total_cost', 50000)
            ->assertJsonPath('data.cost_source', 'receipt');
    }

    public function test_public_station_cost_is_not_computed(): void
    {
        $response = $this->postJson('/api/v1/charging-sessions', [
            'station_name' => 'SPKLU Tanpa Tarif',
            'date' => '2026-12-10',
            'kwh' => 10.0,
            'charging_station_id' => 999999,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.cost_source', 'unknown');
    }

    public function test_public_station_with_receipt_cost_is_saved_as_receipt(): void
    {
        $response = $this->postJson('/api/v1/charging-sessions', [
            'station_name' => 'SPKLU Berbayar',
            'date' => '2026-12-10',
            'kwh' => 20.0,
            'total_cost' => 63000,
            'charging_station_id' => 999999,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.total_cost', 63000)
            ->assertJsonPath('data.cost_source', 'receipt')
            ->assertJsonPath('data.primary_ref', null);
    }

    public function test_free_session_is_not_computed(): void
    {
        UserEnergyProfile::create([
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r1-1300-2200',
            'ppj_rate' => 0.0,
        ]);

        $response = $this->postJson('/api/v1/charging-sessions', [
            'charger_location_id' => $this->homeLocation()->id,
            'date' => '2026-12-10',
            'kwh' => 10.0,
            'total_cost' => 0,
            'cost_source' => 'free',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.total_cost', 0)
            ->assertJsonPath('data.cost_source', 'free');
    }

    public function test_custom_non_home_location_is_not_computed(): void
    {
        UserEnergyProfile::create([
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r1-1300-2200',
            'ppj_rate' => 0.0,
        ]);

        $office = ChargerLocation::create([
            'name' => 'Kantor',
            'latitude' => -6.2,
            'longitude' => 106.8,
            'location_on' => 1,
            'status' => 1,
            'user_id' => $this->authUser->id,
            'data_source' => 'user_custom',
            'verification_status' => 'user_custom',
        ]);

        $response = $this->postJson('/api/v1/charging-sessions', [
            'charger_location_id' => $office->id,
            'date' => '2026-12-10',
            'kwh' => 10.0,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.cost_source', 'unknown');
    }

    public function test_without_energy_profile_cost_stays_unknown(): void
    {
        $response = $this->postJson('/api/v1/charging-sessions', [
            'charger_location_id' => $this->homeLocation()->id,
            'date' => '2026-12-10',
            'kwh' => 10.0,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.cost_source', 'unknown');
    }
}
