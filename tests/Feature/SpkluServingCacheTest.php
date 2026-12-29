<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Response cache jalur sinkron /api/v1/spklu (REVISI 2026-12-29).
 *
 * Latar: shared hosting menolak koneksi MySQL bersamaan (SQLSTATE[HY000]
 * [2002] EPERM) saat gelombang sinkron SPKLU — cache HIT harus menghindari
 * query serving, dan store default 'file' agar tidak membuka koneksi DB.
 */
class SpkluServingCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Store array untuk isolasi test (file store ditest terpisah via
        // nonce_store di VerifyAppSignatureTest).
        config([
            'app_gate.mode' => 'off',
            'spklu_serving.cache_store' => 'array',
        ]);
    }

    public function test_request_sinkron_identik_kedua_nol_query_db(): void
    {
        $url = '/api/v1/spklu?per_page=1000&page=1';

        $this->getJson($url)->assertStatus(200);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $second = $this->getJson($url);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $second->assertStatus(200);
        // Cache HIT array store: tidak ada query MySQL sama sekali.
        $this->assertSame([], $queries, 'cache hit harus nol query DB');
        $this->assertSame('success', $second->json('status'));
    }

    public function test_payload_cache_hit_identik_dengan_miss(): void
    {
        $url = '/api/v1/spklu?per_page=50&page=1';

        $first = $this->getJson($url);
        $second = $this->getJson($url);

        $first->assertStatus(200);
        $second->assertStatus(200);
        $this->assertSame($first->json(), $second->json());
    }

    public function test_request_search_tidak_di_cache(): void
    {
        $url = '/api/v1/spklu?search=jakarta';
        $this->getJson($url)->assertStatus(200);

        $count = $this->countQueries(fn () => $this->getJson($url));

        $this->assertGreaterThan(0, $count, 'request search harus selalu menghitung ulang (tidak di-cache)');
    }

    public function test_request_updated_since_tidak_di_cache(): void
    {
        $url = '/api/v1/spklu?updated_since=2026-12-01T00:00:00Z';
        $this->getJson($url)->assertStatus(200);

        $count = $this->countQueries(fn () => $this->getJson($url));

        $this->assertGreaterThan(0, $count);
    }

    public function test_request_nearby_tidak_di_cache(): void
    {
        $url = '/api/v1/spklu?lat=-6.2&lng=106.8&radius=5';
        $this->getJson($url)->assertStatus(200);

        $count = $this->countQueries(fn () => $this->getJson($url));

        $this->assertGreaterThan(0, $count);
    }

    private function countQueries(\Closure $action): int
    {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $action();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
