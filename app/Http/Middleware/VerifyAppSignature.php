<?php

namespace App\Http\Middleware;

use App\Http\Support\AppGateSignature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * App Gate — gerbang "hanya dari apps resmi" tanpa login (spec 2026-12-26).
 * Validasi berurutan: client dikenal → timestamp ±window → signature HMAC →
 * nonce belum pernah dipakai. Nonce disimpan SETELAH signature sah agar
 * penyerang tak bisa membanjiri cache nonce.
 * Mode: off | log | enforce — lihat config/app_gate.php.
 */
class VerifyAppSignature
{
    public const DETAIL_UNKNOWN = 'unknown_client';
    public const DETAIL_EXPIRED = 'expired_timestamp';
    public const DETAIL_INVALID = 'invalid_signature';
    public const DETAIL_REPLAYED = 'replayed_nonce';

    public function handle(Request $request, Closure $next)
    {
        $mode = (string) config('app_gate.mode', 'off');
        if ($mode === 'off') {
            return $next($request);
        }

        // Jalur ingest machine-to-machine punya bearer token sendiri —
        // bukan klien app; tidak digerbangi (spec §3).
        if ($request->is('api/v1/internal/*')) {
            return $next($request);
        }

        $reason = $this->rejectReason($request);
        if ($reason === null) {
            return $next($request);
        }

        Log::warning('app_gate.reject', [
            'detail' => $reason,
            'client' => (string) $request->header('X-App-Id'),
            'version' => (string) $request->header('X-App-Version'),
            'ip' => $request->ip(),
            'path' => $request->getPathInfo(),
        ]);

        if ($mode === 'log') {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'status' => 'error',
            'message' => 'app_gate_rejected',
            'detail' => $reason,
        ], 401);
    }

    private function rejectReason(Request $request): ?string
    {
        $clientId = (string) $request->header('X-App-Id');
        $clients = (array) config('app_gate.clients', []);
        if ($clientId === '' || ! isset($clients[$clientId])) {
            return self::DETAIL_UNKNOWN;
        }

        $timestamp = (string) $request->header('X-App-Timestamp');
        $window = (int) config('app_gate.timestamp_window', 300);
        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > $window) {
            return self::DETAIL_EXPIRED;
        }

        $nonce = (string) $request->header('X-App-Nonce');
        $signature = (string) $request->header('X-App-Signature');
        if (strlen($nonce) < 16 || $signature === '') {
            return self::DETAIL_INVALID;
        }

        $canonical = AppGateSignature::canonical(
            $request->getMethod(),
            $request->getPathInfo(),
            $timestamp,
            $nonce,
            AppGateSignature::bodyHash($request->getContent()),
        );
        $matches = false;
        foreach ($clients[$clientId] as $secret) {
            if (hash_equals(AppGateSignature::sign((string) $secret, $canonical), $signature)) {
                $matches = true;
                break;
            }
        }
        if (! $matches) {
            return self::DETAIL_INVALID;
        }

        $key = 'app_gate:nonce:'.$clientId.':'.$nonce;
        // nonce_store 'file' di production (REVISI 2026-12-29): gerbang tidak
        // membuka koneksi MySQL — Cache::store(null) = store default.
        $store = Cache::store(config('app_gate.nonce_store'));
        if (! $store->add($key, 1, (int) config('app_gate.nonce_ttl', 600))) {
            return self::DETAIL_REPLAYED;
        }

        return null;
    }
}
