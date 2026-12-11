<?php

namespace Tests\Feature\Api;

class PlnTariffAndEnergyProfileTest extends ApiTestCase
{
    public function test_tariff_list_is_available(): void
    {
        $response = $this->getJson('/api/v1/pln-tariffs');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.discount.window_start', '22:00')
            ->assertJsonFragment(['id' => 'r3-6600plus']);
    }

    public function test_energy_profile_defaults_when_missing(): void
    {
        $response = $this->getJson('/api/v1/my/energy-profile');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.default_tariff_id', null);
    }

    public function test_energy_profile_can_be_saved(): void
    {
        $response = $this->putJson('/api/v1/my/energy-profile', [
            'default_tariff_id' => 'r3-6600plus',
            'ppj_rate' => 0.08,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.default_tariff_id', 'r3-6600plus');

        $this->assertDatabaseHas('user_energy_profiles', [
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r3-6600plus',
        ]);
    }

    public function test_unknown_tariff_is_rejected(): void
    {
        $this->putJson('/api/v1/my/energy-profile', [
            'default_tariff_id' => 'tidak-ada',
        ])->assertStatus(422);
    }
}
