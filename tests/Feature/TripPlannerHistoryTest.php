<?php

namespace Tests\Feature;

use App\Models\TripPlan;
use App\Models\User;
use App\Support\TripPlanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Riwayat per-user harus terisi di SETIAP hitungan sukses, termasuk saat
 * respons datang dari exact cache (tingkat A) — bukan hanya hitungan pertama.
 */
class TripPlannerHistoryTest extends TestCase
{
    use RefreshDatabase;

    private const VEHICLE = 'hyundai-ioniq5-lr';

    private array $origin = ['lat' => -6.2088, 'lon' => 106.8456];

    private array $destination = ['lat' => -7.2575, 'lon' => 112.7522];

    /** Isi exact cache dgn respons planner yang sudah valid (tanpa memanggil planner). */
    private function warmCache(array $plan): void
    {
        Cache::put(
            TripPlanner::exactCacheKey($this->origin, $this->destination, self::VEHICLE, []),
            $plan,
            60,
        );
    }

    private function plan(string $uuid, array $extra = []): array
    {
        return array_merge([
            'status' => 'ok',
            'plan_uuid' => $uuid,
            'route' => ['distance_km' => 782.4, 'duration_min' => 588],
            'energy' => ['arrival_soc' => 11.2, 'energy_kwh' => 98.1],
        ], $extra);
    }

    public function test_cache_hit_still_records_the_plan_for_the_user(): void
    {
        $user = User::factory()->create();
        $this->warmCache($this->plan('11111111-1111-4111-8111-111111111111'));

        $resp = TripPlanner::quick($this->origin, $this->destination, [], $user->id);

        $this->assertSame('ok', $resp['status']);
        $history = TripPlanner::history($user->id);
        $this->assertCount(1, $history);
        $this->assertSame('11111111-1111-4111-8111-111111111111', $history[0]['plan_uuid']);
        $this->assertEquals($user->id, (int) TripPlan::query()->find($history[0]['plan_uuid'])->user_id);
    }

    public function test_cache_hit_reusing_your_own_plan_does_not_duplicate(): void
    {
        $user = User::factory()->create();
        $this->warmCache($this->plan('22222222-2222-4222-8222-222222222222'));

        TripPlanner::quick($this->origin, $this->destination, [], $user->id);
        TripPlanner::quick($this->origin, $this->destination, [], $user->id);

        $this->assertCount(1, TripPlanner::history($user->id));
    }

    public function test_guest_plan_is_adopted_by_the_first_logged_in_user(): void
    {
        $user = User::factory()->create();
        $uuid = '33333333-3333-4333-8333-333333333333';
        $this->warmCache($this->plan($uuid));

        // Sesi guest memakai cache → tidak menulis apa pun.
        TripPlanner::quick($this->origin, $this->destination, [], null);
        // Lalu user yang sama login & menghitung ulang (masih cache kena).
        $resp = TripPlanner::quick($this->origin, $this->destination, [], $user->id);

        $this->assertSame($uuid, $resp['plan_uuid']);
        $rows = TripPlan::query()->where('plan_uuid', $uuid)->get();
        $this->assertCount(1, $rows);
        $this->assertEquals($user->id, (int) $rows[0]->user_id);
    }

    public function test_plan_owned_by_another_user_is_cloned_not_stolen(): void
    {
        [$alice, $bob] = User::factory()->count(2)->create();
        $uuid = '44444444-4444-4444-8444-444444444444';
        $this->warmCache($this->plan($uuid));

        $aliceResp = TripPlanner::quick($this->origin, $this->destination, [], $alice->id);
        $bobResp = TripPlanner::quick($this->origin, $this->destination, [], $bob->id);

        // Alice tetap pemilik baris asli; Bob mendapat salinan dgn uuid sendiri.
        $this->assertSame($uuid, $aliceResp['plan_uuid']);
        $this->assertNotSame($uuid, $bobResp['plan_uuid']);
        $this->assertSame($uuid, TripPlanner::history($alice->id)[0]['plan_uuid']);
        $this->assertSame($bobResp['plan_uuid'], TripPlanner::history($bob->id)[0]['plan_uuid']);
        $this->assertEquals($alice->id, (int) TripPlan::query()->find($uuid)->user_id);
        // Isi respons kloning identik (jarak/durasi tetap sama).
        $this->assertSame($aliceResp['route'], $bobResp['route']);
    }

    public function test_cached_error_response_is_not_recorded(): void
    {
        $user = User::factory()->create();
        $this->warmCache(['status' => 'error', 'detail' => 'valhalla tidak bisa menemukan rute']);

        TripPlanner::quick($this->origin, $this->destination, [], $user->id);

        $this->assertSame(0, TripPlan::query()->count());
    }

    public function test_history_orders_by_most_recently_used(): void
    {
        $user = User::factory()->create();
        $old = TripPlan::query()->create([
            'plan_uuid' => '55555555-5555-4555-8555-555555555555',
            'user_id' => $user->id,
            'origin_lat' => -6.2, 'origin_lon' => 106.8, 'dest_lat' => -7.25, 'dest_lon' => 112.75,
            'vehicle' => self::VEHICLE, 'summary' => [], 'response' => [],
            'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
        ]);
        $newer = TripPlan::query()->create([
            'plan_uuid' => '66666666-6666-4666-8666-666666666666',
            'user_id' => $user->id,
            'origin_lat' => -6.9, 'origin_lon' => 107.6, 'dest_lat' => -7.25, 'dest_lon' => 112.75,
            'vehicle' => self::VEHICLE, 'summary' => [], 'response' => [],
            'created_at' => now()->subHour(), 'updated_at' => now()->subHour(),
        ]);

        // Trip lama dipakai lagi via cache → naik ke paling atas.
        $this->warmCache($this->plan($old->plan_uuid));
        TripPlanner::quick($this->origin, $this->destination, [], $user->id);

        $history = TripPlanner::history($user->id);
        $this->assertSame($old->plan_uuid, $history[0]['plan_uuid']);
        $this->assertSame($newer->plan_uuid, $history[1]['plan_uuid']);
    }

    /** Jalur HTTP penuh: POST /planner/quick dgn bearer sanctum (tanpa
     *  middleware auth di route) → user tetap ter-resolve & plan tersimpan. */
    public function test_http_quick_with_bearer_token_persists_for_the_user(): void
    {
        $user = User::factory()->create();
        $uuid = '77777777-7777-4777-8777-777777777777';
        $this->warmCache($this->plan($uuid));

        $resp = $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/planner/quick', [
                'origin' => ['lat' => $this->origin['lat'], 'lon' => $this->origin['lon']],
                'destination' => ['lat' => $this->destination['lat'], 'lon' => $this->destination['lon']],
                'vehicle' => self::VEHICLE,
            ]);

        $resp->assertOk()->assertJsonPath('status', 'ok');

        $history = TripPlanner::history($user->id);
        $this->assertCount(1, $history);
        $this->assertEquals($user->id, (int) TripPlan::query()->find($history[0]['plan_uuid'])->user_id);
    }
}
