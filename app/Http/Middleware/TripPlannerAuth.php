<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Gerbang auth Trip Planner — dikendalikan env TRIP_PLANNER_REQUIRE_AUTH
 * (default false: masa pengumpulan data analitik tetap terbuka). Bila aktif,
 * tamu ditolak 401 dengan penanda `login_required` agar app bisa mengarahkan
 * ke alur login lalu menghitung ulang otomatis.
 */
class TripPlannerAuth
{
    public function handle(Request $request, Closure $next)
    {
        if (config('services.trip_planner.require_auth') && ! $request->user('sanctum')) {
            return response()->json([
                'success' => false,
                'status' => 'error',
                'message' => 'login_required',
                'detail' => 'Trip Planner memerlukan login',
            ], 401);
        }

        return $next($request);
    }
}
