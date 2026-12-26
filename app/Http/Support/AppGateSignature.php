<?php

namespace App\Http\Support;

/**
 * Canonical string + HMAC untuk App Gate (spec 2026-12-26). Kelas murni —
 * tanpa HTTP — supaya mudah di-unit-test dan dipakai ulang middleware.
 */
final class AppGateSignature
{
    public static function canonical(
        string $method,
        string $path,
        string $timestamp,
        string $nonce,
        string $bodyHash,
    ): string {
        return implode("\n", [
            strtoupper($method),
            $path,
            $timestamp,
            $nonce,
            $bodyHash,
        ]);
    }

    public static function bodyHash(string $body): string
    {
        return hash('sha256', $body);
    }

    public static function sign(string $secret, string $canonical): string
    {
        return hash_hmac('sha256', $canonical, $secret);
    }
}
