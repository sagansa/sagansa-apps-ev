<?php

namespace Tests\Unit;

use App\Http\Support\AppGateSignature;
use Tests\TestCase;

class AppGateSignatureTest extends TestCase
{
    public function test_body_hash_kosong_adalah_sha256_string_kosong(): void
    {
        $this->assertSame(
            'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
            AppGateSignature::bodyHash('')
        );
    }

    public function test_body_hash_pakai_sha256_lowercase(): void
    {
        $this->assertSame(
            hash('sha256', '{"a":1}'),
            AppGateSignature::bodyHash('{"a":1}')
        );
    }

    public function test_canonical_dipisah_newline_urutan_tetap(): void
    {
        $canonical = AppGateSignature::canonical(
            'get', '/api/v1/spklu', '1000000000', 'nonce1234567890',
            'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855'
        );
        $this->assertSame(
            "GET\n/api/v1/spklu\n1000000000\nnonce1234567890"
            ."\ne3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
            $canonical
        );
    }

    public function test_sign_cocok_dengan_hash_hmac_php(): void
    {
        $canonical = "POST\n/api/v1/auth/login\n1766700000\nabcdefgh12345678"
            ."\n".hash('sha256', '{"email":"a@b.c"}');
        $this->assertSame(
            hash_hmac('sha256', $canonical, 'secret-rahasia'),
            AppGateSignature::sign('secret-rahasia', $canonical)
        );
    }
}
