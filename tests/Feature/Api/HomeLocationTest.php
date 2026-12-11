<?php

namespace Tests\Feature\Api;

class HomeLocationTest extends ApiTestCase
{
    public function test_it_creates_home_location_once(): void
    {
        $first = $this->postJson('/api/v1/my/charging-locations/home', [
            'latitude' => -6.2,
            'longitude' => 106.8,
        ]);

        $first->assertOk()->assertJsonPath('data.location_on', 2);
        $id = $first->json('data.id');

        $second = $this->postJson('/api/v1/my/charging-locations/home', []);
        $second->assertOk();
        $this->assertSame($id, $second->json('data.id'));
    }

    public function test_home_location_is_scoped_to_user(): void
    {
        $this->postJson('/api/v1/my/charging-locations/home', [])->assertOk();

        $other = \App\Models\User::factory()->create();
        \Laravel\Sanctum\Sanctum::actingAs($other, abilities: ['*']);

        $response = $this->postJson('/api/v1/my/charging-locations/home', []);
        $response->assertOk();
        $this->assertNotSame(1, $response->json('data.id'));
    }
}
