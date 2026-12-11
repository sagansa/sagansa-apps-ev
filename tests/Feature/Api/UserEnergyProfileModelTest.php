<?php

namespace Tests\Feature\Api;

use App\Models\UserEnergyProfile;

class UserEnergyProfileModelTest extends ApiTestCase
{
    public function test_profile_is_unique_per_user(): void
    {
        UserEnergyProfile::create([
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r3-6600plus',
            'ppj_rate' => 0.08,
        ]);

        $this->expectException(\Illuminate\Database\QueryException::class);

        UserEnergyProfile::create([
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r1-1300-2200',
            'ppj_rate' => 0.024,
        ]);
    }

    public function test_can_read_profile_for_user(): void
    {
        UserEnergyProfile::create([
            'user_id' => $this->authUser->id,
            'default_tariff_id' => 'r3-6600plus',
            'ppj_rate' => 0.08,
        ]);

        $profile = UserEnergyProfile::forUser($this->authUser->id);

        $this->assertSame('r3-6600plus', $profile?->default_tariff_id);
        $this->assertSame(0.08, $profile?->ppj_rate);
    }
}
