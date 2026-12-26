<?php

namespace Tests\Feature;

use App\Http\Support\AppGateSignature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AppGateRouteTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'secret-feature';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app_gate.mode' => 'enforce',
            'app_gate.clients' => ['tools' => [self::SECRET]],
        ]);
    }

    private function signedHeaders(string $method, string $path, string $body = ''): array
    {
        $timestamp = (string) time();
        $nonce = 'nonce'.bin2hex(random_bytes(9));
        $canonical = AppGateSignature::canonical(
            $method, $path, $timestamp, $nonce, AppGateSignature::bodyHash($body),
        );
        return [
            'X-App-Id' => 'tools',
            'X-App-Timestamp' => $timestamp,
            'X-App-Nonce' => $nonce,
            'X-App-Signature' => AppGateSignature::sign(self::SECRET, $canonical),
            'X-App-Version' => 'test',
        ];
    }

    public function test_spklu_tanpa_signature_ditolak_401(): void
    {
        $this->getJson('/api/v1/spklu')
            ->assertStatus(401)
            ->assertJson([
                'success' => false,
                'status' => 'error',
                'message' => 'app_gate_rejected',
                'detail' => 'unknown_client',
            ]);
    }

    public function test_spklu_dengan_signature_valid_200(): void
    {
        Cache::clear();
        $this->get('/api/v1/spklu', $this->signedHeaders('GET', '/api/v1/spklu'))
            ->assertStatus(200);
    }

    public function test_spklu_dengan_signature_valid_200_query_string_ikut(): void
    {
        Cache::clear();
        $this->get(
            '/api/v1/spklu?per_page=5&page=1',
            $this->signedHeaders('GET', '/api/v1/spklu'),
        )->assertStatus(200);
    }

    public function test_post_login_tanpa_signature_ditolak(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'a@b.c', 'password' => 'x'])
            ->assertStatus(401)
            ->assertJsonPath('detail', 'unknown_client');
    }

    public function test_post_login_dengan_signature_lolos_gate_ke_validasi_auth(): void
    {
        Cache::clear();
        $body = json_encode(['email' => 'a@b.c', 'password' => 'x']);
        $this->postJson('/api/v1/auth/login', ['email' => 'a@b.c', 'password' => 'x'],
            $this->signedHeaders('POST', '/api/v1/auth/login', $body ?: ''))
            ->assertStatus(401)
            ->assertJsonPath('detail', null) // gate lolos → error dari AuthController (validasi kredensial), BUKAN app_gate_rejected
            ->assertJsonMissing(['message' => 'app_gate_rejected']);
    }

    public function test_internal_import_tetap_bebas_gate(): void
    {
        // internal/* dikecualikan gate — tanpa header app gate pun tidak
        // kena 401 app_gate_rejected (auth internal dicek di controller).
        $this->postJson('/api/v1/internal/spklu/nonexistent-import', ['x' => 1])
            ->assertStatus(401)
            ->assertJsonMissing(['message' => 'app_gate_rejected']);
    }
}
