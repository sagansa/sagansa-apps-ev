<?php

namespace Tests\Unit;

use App\Http\Middleware\VerifyAppSignature;
use App\Http\Support\AppGateSignature;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class VerifyAppSignatureTest extends TestCase
{
    private const SECRET = 'secret-uji';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app_gate.mode' => 'enforce',
            'app_gate.clients' => ['tools' => [self::SECRET]],
        ]);
    }

    private function handle(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        return app(VerifyAppSignature::class)
            ->handle($request, fn (Request $r) => new \Illuminate\Http\Response('passed'));
    }

    private function signed(Request $request, string $secret = self::SECRET): Request
    {
        $timestamp = (string) time();
        $nonce = 'nonce'.str_repeat('x', 18);
        $canonical = AppGateSignature::canonical(
            $request->getMethod(), $request->getPathInfo(), $timestamp, $nonce,
            AppGateSignature::bodyHash($request->getContent()),
        );
        $request->headers->set('X-App-Id', 'tools');
        $request->headers->set('X-App-Timestamp', $timestamp);
        $request->headers->set('X-App-Nonce', $nonce);
        $request->headers->set('X-App-Signature', AppGateSignature::sign($secret, $canonical));
        return $request;
    }

    public function test_mode_off_langsung_lolos_tanpa_header(): void
    {
        config(['app_gate.mode' => 'off']);
        $resp = $this->handle(Request::create('/api/v1/spklu', 'GET'));
        $this->assertSame('passed', $resp->getContent());
    }

    public function test_path_internal_tidak_digate(): void
    {
        $resp = $this->handle(Request::create('/api/v1/internal/spklu/voltron-import', 'POST'));
        $this->assertSame('passed', $resp->getContent());
    }

    public function test_tanpa_header_ditolak_unknown_client(): void
    {
        $resp = $this->handle(Request::create('/api/v1/spklu', 'GET'));
        $this->assertSame(401, $resp->getStatusCode());
        $this->assertSame(
            ['success' => false, 'status' => 'error', 'message' => 'app_gate_rejected', 'detail' => 'unknown_client'],
            json_decode($resp->getContent(), true)
        );
    }

    public function test_client_tak_dikenal_ditolak(): void
    {
        $req = $this->signed(Request::create('/api/v1/spklu', 'GET'));
        $req->headers->set('X-App-Id', 'penyusup');
        $this->assertSame(401, $this->handle($req)->getStatusCode());
    }

    public function test_timestamp_kadaluarsa_ditolak(): void
    {
        $req = $this->signed(Request::create('/api/v1/spklu', 'GET'));
        $req->headers->set('X-App-Timestamp', (string) (time() - 301));
        $body = json_decode($this->handle($req)->getContent(), true);
        $this->assertSame('expired_timestamp', $body['detail']);
    }

    public function test_timestamp_non_angka_ditolak(): void
    {
        $req = $this->signed(Request::create('/api/v1/spklu', 'GET'));
        $req->headers->set('X-App-Timestamp', 'bukan-angka');
        $body = json_decode($this->handle($req)->getContent(), true);
        $this->assertSame('expired_timestamp', $body['detail']);
    }

    public function test_signature_salah_ditolak(): void
    {
        $req = $this->signed(Request::create('/api/v1/spklu', 'GET'));
        $req->headers->set('X-App-Signature', str_repeat('0', 64));
        $body = json_decode($this->handle($req)->getContent(), true);
        $this->assertSame('invalid_signature', $body['detail']);
    }

    public function test_nonce_pendek_ditolak_invalid_signature(): void
    {
        $req = $this->signed(Request::create('/api/v1/spklu', 'GET'));
        $req->headers->set('X-App-Nonce', 'pendek');
        $body = json_decode($this->handle($req)->getContent(), true);
        $this->assertSame('invalid_signature', $body['detail']);
    }

    public function test_signature_valid_lolos(): void
    {
        Cache::clear();
        $resp = $this->handle($this->signed(Request::create('/api/v1/spklu', 'GET')));
        $this->assertSame('passed', $resp->getContent());
    }

    public function test_nonce_replay_ditolak(): void
    {
        Cache::clear();
        $req = $this->signed(Request::create('/api/v1/spklu', 'GET'));
        $this->assertSame('passed', $this->handle($req)->getContent());
        $body = json_decode($this->handle(clone $req)->getContent(), true);
        $this->assertSame('replayed_nonce', $body['detail']);
    }

    public function test_mode_log_tetap_lolos_walau_invalid(): void
    {
        config(['app_gate.mode' => 'log']);
        $resp = $this->handle(Request::create('/api/v1/spklu', 'GET'));
        $this->assertSame('passed', $resp->getContent());
    }

    public function test_secret_prev_juga_sah_rotasi(): void
    {
        Cache::clear();
        config(['app_gate.clients' => ['tools' => ['secret-baru', self::SECRET]]]);
        $resp = $this->handle($this->signed(Request::create('/api/v1/spklu', 'GET')));
        $this->assertSame('passed', $resp->getContent());
    }

    public function test_nonce_store_konfigurasi_dihormati_replay_tetap_terdeteksi(): void
    {
        // REVISI 2026-12-29: production memakai store 'file' agar gerbang
        // tidak membuka koneksi MySQL saat gelombang sinkron SPKLU.
        Cache::store('file')->clear();
        config(['app_gate.nonce_store' => 'file']);
        $req = $this->signed(Request::create('/api/v1/spklu', 'GET'));
        $this->assertSame('passed', $this->handle($req)->getContent());
        $body = json_decode($this->handle(clone $req)->getContent(), true);
        $this->assertSame('replayed_nonce', $body['detail']);
        // Nonce benar-benar tersimpan di store 'file', bukan store default.
        $this->assertTrue(Cache::store('file')->has('app_gate:nonce:tools:'.$req->header('X-App-Nonce')));
        Cache::store('file')->clear();
    }
}
