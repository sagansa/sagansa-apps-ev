<?php

namespace Tests\Feature\Api;

use App\Models\Charge;
use App\Models\ChargerLocation;
use App\Models\OdometerCheckpoint;
use App\Models\UserEnergyProfile;
use App\Models\Vehicle;

/**
 * Isolasi Fase A dari perilaku existing.
 *
 * Semua test di sini membuktikan bahwa user yang TIDAK opting-in mendapat
 * perilaku persis seperti sebelum Fase A — angka dashboard, biaya sesi home,
 * dan tabel checkpoint tidak berubah.
 */
class FaseAIsolationTest extends ApiTestCase
{
    private function homeLocation(): ChargerLocation
    {
        return ChargerLocation::create([
            'name' => 'Rumah', 'latitude' => -6.2, 'longitude' => 106.8,
            'location_on' => 2, 'status' => 1, 'user_id' => $this->authUser->id,
            'data_source' => 'user_custom', 'verification_status' => 'user_custom',
        ]);
    }

    // ── Jarak: legacy vs checkpoint ──────────────────────────────────

    private function seedDistanceData(Vehicle $vehicle): void
    {
        Charge::create([
            'user_id' => $this->authUser->id,
            'vehicle_id' => $vehicle->id,
            'date' => '2026-12-01',
            'kWh' => 20,
            'total_cost' => 50000,
            'km_before' => 1000,
            'km_now' => 1100,
        ]);

        OdometerCheckpoint::create([
            'user_id' => $this->authUser->id, 'vehicle_id' => $vehicle->id,
            'km' => 1000, 'captured_at' => '2026-12-01 08:00:00', 'source' => 'manual',
        ]);
        OdometerCheckpoint::create([
            'user_id' => $this->authUser->id, 'vehicle_id' => $vehicle->id,
            'km' => 5000, 'captured_at' => '2026-12-05 08:00:00', 'source' => 'manual',
        ]);
    }

    public function test_distance_stays_legacy_when_not_opted_in(): void
    {
        $vehicle = Vehicle::factory()->for($this->authUser)->create();
        $this->seedDistanceData($vehicle);

        $response = $this->getJson(
            '/api/v1/charging-sessions/analytics?vehicle_id='.$vehicle->id
            .'&date_from=2026-12-01&date_to=2026-12-31'
        );

        // Legacy = Σ(km_now) − Σ(km_before) = 1100 − 1000 = 100 km.
        // Checkpoint (5000 − 1000 = 4000 km) TIDAK boleh mengambil alih.
        $response->assertOk()
            ->assertJsonPath('data.distance_source', 'session')
            ->assertJsonPath('data.total_distance_km', 100);
    }

    public function test_checkpoint_distance_used_when_opted_in(): void
    {
        $vehicle = Vehicle::factory()->for($this->authUser)->create();
        UserEnergyProfile::create([
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r1-1300-2200',
            'ppj_rate' => 0.0,
            'use_checkpoint_distance' => true,
        ]);
        $this->seedDistanceData($vehicle);

        $response = $this->getJson(
            '/api/v1/charging-sessions/analytics?vehicle_id='.$vehicle->id
            .'&date_from=2026-12-01&date_to=2026-12-31'
        );

        $response->assertOk()
            ->assertJsonPath('data.distance_source', 'checkpoint')
            ->assertJsonPath('data.total_distance_km', 4000);
    }

    public function test_preference_defaults_to_off(): void
    {
        UserEnergyProfile::create([
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r1-1300-2200',
            'ppj_rate' => 0.0,
        ]);

        $this->assertFalse(UserEnergyProfile::useCheckpointDistance((int) $this->authUser->id));
    }

    // ── Biaya home: hanya bila profil terisi ─────────────────────────

    public function test_no_cost_computed_without_profile(): void
    {
        $response = $this->postJson('/api/v1/charging-sessions', [
            'charger_location_id' => $this->homeLocation()->id,
            'date' => '2026-12-10',
            'kwh' => 10.0,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.cost_source', 'unknown')
            ->assertJsonPath('data.total_cost', null);
    }

    public function test_tariff_id_in_request_alone_does_not_trigger_computation(): void
    {
        $response = $this->postJson('/api/v1/charging-sessions', [
            'charger_location_id' => $this->homeLocation()->id,
            'date' => '2026-12-10',
            'kwh' => 10.0,
            'tariff_id' => 'r1-1300-2200',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.cost_source', 'unknown');
    }

    public function test_cost_computed_when_profile_exists(): void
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
        ]);

        $response->assertStatus(201)->assertJsonPath('data.cost_source', 'computed');
        $this->assertEqualsWithDelta(14447.0, $response->json('data.total_cost'), 1.0);
    }

    // ── Checkpoint: tidak dibuat tanpa opt-in ────────────────────────

    public function test_no_checkpoint_created_without_opt_in(): void
    {
        $vehicle = Vehicle::factory()->for($this->authUser)->create();

        $this->postJson('/api/v1/charging-sessions', [
            'vehicle_id' => $vehicle->id,
            'station_name' => 'SPKLU Uji',
            'date' => '2026-12-10',
            'km_now' => 20000.0,
        ])->assertStatus(201);

        $this->assertDatabaseCount('odometer_checkpoints', 0);
    }

    public function test_checkpoint_created_when_opted_in(): void
    {
        $vehicle = Vehicle::factory()->for($this->authUser)->create();
        UserEnergyProfile::create([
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

        // Default connection: di testing, model memakai koneksi default
        // (trait UsesDefaultConnectionWhenTesting) dan transaksi test berjalan
        // di koneksi itu — assertion pada koneksi lain tak melihat datanya.
        $this->assertDatabaseHas('odometer_checkpoints', [
            'user_id' => $this->authUser->id,
            'vehicle_id' => $vehicle->id,
            'km' => 20000.0,
            'source' => 'manual',
        ]);
    }

    // ── Sumber kWh: tidak diturunkan otomatis ────────────────────────

    public function test_kwh_source_does_not_flip_is_kwh_measured(): void
    {
        $charge = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-01',
            'kWh' => 10,
            'is_kwh_measured' => false,
            'kwh_source' => 'measured',
        ]);

        $this->assertFalse((bool) $charge->fresh()->is_kwh_measured);
    }

    public function test_kwh_source_defaults_to_unknown_without_explicit_value(): void
    {
        $charge = Charge::create([
            'user_id' => $this->authUser->id,
            'date' => '2026-12-01',
            'kWh' => 10,
            'is_kwh_measured' => true,
        ]);

        $this->assertNull($charge->fresh()->kwh_source);
    }
}
